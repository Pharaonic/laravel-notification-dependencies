<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Comment;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\SoftOrder;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;

beforeEach(function () {
    Event::fake([DependentNotificationsDeleted::class]);
});

test('deleting a dependency dispatches one event with every deleted notification', function () {
    $order = orderWithNotifications(3);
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
});

test('nothing is dispatched when no notification depended on the model', function () {
    Order::create()->delete();

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('a kept soft deleted dependency dispatches on force delete', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);
    $order = SoftOrder::create();
    User::create()->notify((new DependentNotification)->dependsOn($order));

    $order->delete();
    Event::assertNotDispatched(DependentNotificationsDeleted::class);

    $order->forceDelete();
    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('a kept permanent delete dispatches nothing', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);
    $order = orderWithNotifications(1);

    $order->delete();

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('models without the trait dispatch with all_models', function () {
    config(['pharaonic.notification-dependencies.all_models' => true]);
    $dependency = User::create();
    User::create()->notify((new DependentNotification)->dependsOn($dependency));

    $dependency->delete();

    Event::assertDispatched(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) use ($dependency) {
        return $event->dependency->is($dependency) && count($event->notificationIds) === 1;
    });
});

test('the event waits for the outer commit', function () {
    $order = orderWithNotifications(1);

    DB::beginTransaction();
    DB::transaction(function () use ($order) {
        $order->delete();
    });
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
    DB::commit();

    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('a rolled back deletion dispatches nothing even after a later commit', function () {
    $order = orderWithNotifications(1);

    DB::beginTransaction();
    $order->delete();
    DB::rollBack();

    DB::transaction(function () {
        Order::create();
    });

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
    $this->assertSame(1, $this->notificationCount());
});

test('an inner commit rolled back by the outer transaction dispatches nothing', function () {
    $order = orderWithNotifications(1);

    DB::beginTransaction();
    DB::beginTransaction();
    $order->delete();
    DB::commit();
    DB::rollBack();

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('an inner commit dispatches once when the outer transaction commits', function () {
    $order = orderWithNotifications(1);

    DB::beginTransaction();
    DB::beginTransaction();
    $order->delete();
    DB::commit();
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
    DB::commit();

    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('the events option turns them off', function () {
    config(['pharaonic.notification-dependencies.events' => false]);

    orderWithNotifications(1)->delete();

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
    $this->assertSame(0, $this->notificationCount());
});

test('the scope suppresses them and returns the result', function () {
    $order = orderWithNotifications(1);

    $result = Order::withoutDependentNotificationEvents(function () use ($order) {
        $order->delete();

        return 'done';
    });

    $this->assertSame('done', $result);
    $this->assertSame(0, $this->notificationCount());
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('scopes nest and apply to every model', function () {
    $first = orderWithNotifications(1);
    $second = orderWithNotifications(1);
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
});

test('a throwing scope restores the events', function () {
    try {
        Order::withoutDependentNotificationEvents(function () {
            throw new RuntimeException('Inside the scope.');
        });
    } catch (RuntimeException $e) {
        $this->assertSame('Inside the scope.', $e->getMessage());
    }

    orderWithNotifications(1)->delete();

    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('a deletion inside the scope stays silent when it commits later', function () {
    $order = orderWithNotifications(1);

    DB::beginTransaction();
    Order::withoutDependentNotificationEvents(function () use ($order) {
        $order->delete();
    });
    DB::commit();

    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('consecutive deletions dispatch one event each', function () {
    $first = orderWithNotifications(2);
    $second = orderWithNotifications(1);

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
});

function orderWithNotifications(int $count): Order
{
    $order = Order::create();
    $user = User::create();

    for ($i = 0; $i < $count; $i++) {
        $user->notify((new DependentNotification)->dependsOn($order));
    }

    return $order;
}
