<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Comment;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\SoftOrder;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;
use RuntimeException;

class EventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([DependentNotificationsDeleted::class]);
    }

    public function test_deleting_a_dependency_dispatches_one_event_with_every_deleted_notification(): void
    {
        $order = $this->orderWithNotifications(3);
        $ids = DB::table('notifications')->pluck('id')->map(function ($id) {
            return (string) $id;
        })->sort()->values()->all();

        $order->delete();

        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
        Event::assertDispatched(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) use ($order, $ids) {
            $deleted = $event->notificationIds;
            sort($deleted);

            return $event->dependency->is($order) && $deleted === $ids;
        });
    }

    public function test_nothing_is_dispatched_when_no_notification_depended_on_the_model(): void
    {
        Order::create()->delete();

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_a_kept_soft_deleted_dependency_dispatches_on_force_delete(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);
        $order = SoftOrder::create();
        User::create()->notify((new DependentNotification)->dependsOn($order));

        $order->delete();
        Event::assertNotDispatched(DependentNotificationsDeleted::class);

        $order->forceDelete();
        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_a_kept_permanent_delete_dispatches_nothing(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);
        $order = $this->orderWithNotifications(1);

        $order->delete();

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_models_without_the_trait_dispatch_with_all_models(): void
    {
        config(['pharaonic.notification-dependencies.all_models' => true]);
        $dependency = User::create();
        User::create()->notify((new DependentNotification)->dependsOn($dependency));

        $dependency->delete();

        Event::assertDispatched(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) use ($dependency) {
            return $event->dependency->is($dependency) && count($event->notificationIds) === 1;
        });
    }

    public function test_the_event_waits_for_the_outer_commit(): void
    {
        $order = $this->orderWithNotifications(1);

        DB::beginTransaction();
        DB::transaction(function () use ($order) {
            $order->delete();
        });
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
        DB::commit();

        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_a_rolled_back_deletion_dispatches_nothing_even_after_a_later_commit(): void
    {
        $order = $this->orderWithNotifications(1);

        DB::beginTransaction();
        $order->delete();
        DB::rollBack();

        DB::transaction(function () {
            Order::create();
        });

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
        $this->assertSame(1, $this->notificationCount());
    }

    public function test_an_inner_commit_rolled_back_by_the_outer_transaction_dispatches_nothing(): void
    {
        $order = $this->orderWithNotifications(1);

        DB::beginTransaction();
        DB::beginTransaction();
        $order->delete();
        DB::commit();
        DB::rollBack();

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_an_inner_commit_dispatches_once_when_the_outer_transaction_commits(): void
    {
        $order = $this->orderWithNotifications(1);

        DB::beginTransaction();
        DB::beginTransaction();
        $order->delete();
        DB::commit();
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
        DB::commit();

        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_the_events_option_turns_them_off(): void
    {
        config(['pharaonic.notification-dependencies.events' => false]);

        $this->orderWithNotifications(1)->delete();

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
        $this->assertSame(0, $this->notificationCount());
    }

    public function test_the_scope_suppresses_them_and_returns_the_result(): void
    {
        $order = $this->orderWithNotifications(1);

        $result = Order::withoutDependentNotificationEvents(function () use ($order) {
            $order->delete();

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(0, $this->notificationCount());
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_scopes_nest_and_apply_to_every_model(): void
    {
        $first = $this->orderWithNotifications(1);
        $second = $this->orderWithNotifications(1);
        $comment = Comment::create();
        User::create()->notify((new DependentNotification)->dependsOn($comment));

        Order::withoutDependentNotificationEvents(function () use ($first, $comment) {
            Comment::withoutDependentNotificationEvents(function () use ($comment) {
                $comment->delete();
            });

            $first->delete();
        });

        Event::assertNotDispatched(DependentNotificationsDeleted::class);

        $second->delete();
        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_a_throwing_scope_restores_the_events(): void
    {
        try {
            Order::withoutDependentNotificationEvents(function () {
                throw new RuntimeException('Inside the scope.');
            });
        } catch (RuntimeException $e) {
            $this->assertSame('Inside the scope.', $e->getMessage());
        }

        $this->orderWithNotifications(1)->delete();

        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_a_deletion_inside_the_scope_stays_silent_when_it_commits_later(): void
    {
        $order = $this->orderWithNotifications(1);

        DB::beginTransaction();
        Order::withoutDependentNotificationEvents(function () use ($order) {
            $order->delete();
        });
        DB::commit();

        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_consecutive_deletions_dispatch_one_event_each(): void
    {
        $first = $this->orderWithNotifications(2);
        $second = $this->orderWithNotifications(1);

        DB::transaction(function () use ($first, $second) {
            $first->delete();
            $second->delete();
        });

        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 2);
        Event::assertDispatched(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) use ($first) {
            return $event->dependency->is($first) && count($event->notificationIds) === 2;
        });
        Event::assertDispatched(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) use ($second) {
            return $event->dependency->is($second) && count($event->notificationIds) === 1;
        });
    }

    private function orderWithNotifications(int $count): Order
    {
        $order = Order::create();
        $user = User::create();

        for ($i = 0; $i < $count; $i++) {
            $user->notify((new DependentNotification)->dependsOn($order));
        }

        return $order;
    }
}
