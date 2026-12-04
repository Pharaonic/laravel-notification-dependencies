<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\QueuedNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\SoftOrder;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

class SoftDeleteTest extends TestCase
{
    public function test_a_soft_delete_deletes_the_notification_by_default(): void
    {
        $this->assertTrue(config('pharaonic.notification-dependencies.cleanup_on_soft_delete'));
        $this->assertNull(config('pharaonic.notification-dependencies.delete_on_soft_delete'));

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();

        $this->assertTrue($order->trashed());
        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_a_soft_delete_keeps_the_notification_until_force_delete_when_disabled(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();

        $this->assertTrue($order->trashed());
        $this->assertSame(1, $this->notificationCount());

        $order->restore();
        $order->delete();
        $this->assertSame(1, $this->notificationCount());

        $order->forceDelete();

        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_force_deleting_a_model_that_was_never_soft_deleted(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->forceDelete();

        $this->assertSame(0, $this->notificationCount());
    }

    public function test_a_soft_deleted_model_can_be_a_dependency_when_soft_deletes_do_not_invalidate(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $order->delete();

        $user->notify(new QueuedNotification($order));

        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
    }

    public function test_a_soft_deleted_dependency_discards_the_notification_by_default(): void
    {
        $user = User::create();
        $order = SoftOrder::create();
        $order->delete();

        $user->notify(new QueuedNotification($order));

        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_the_former_delete_on_soft_delete_name_still_keeps_them(): void
    {
        config(['pharaonic.notification-dependencies.delete_on_soft_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();
        $this->assertSame(1, $this->notificationCount());

        $order->forceDelete();
        $this->assertSame(0, $this->notificationCount());
    }

    public function test_the_former_name_wins_while_a_config_still_sets_it(): void
    {
        config([
            'pharaonic.notification-dependencies.delete_on_soft_delete' => true,
            'pharaonic.notification-dependencies.cleanup_on_soft_delete' => false,
        ]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();

        $this->assertSame(0, $this->notificationCount());
    }

    public function test_a_soft_deleted_model_can_be_a_dependency_under_the_former_name(): void
    {
        config(['pharaonic.notification-dependencies.delete_on_soft_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $order->delete();

        $user->notify(new QueuedNotification($order));

        $this->assertSame(1, $this->notificationCount());
    }

    public function test_force_delete_keeps_them_when_force_delete_cleanup_is_off(): void
    {
        config([
            'pharaonic.notification-dependencies.cleanup_on_soft_delete' => false,
            'pharaonic.notification-dependencies.cleanup_on_force_delete' => false,
        ]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();
        $order->forceDelete();

        $this->assertFalse(SoftOrder::withTrashed()->whereKey($order->getKey())->exists());
        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
    }

    public function test_a_model_without_soft_deletes_keeps_them_when_force_delete_cleanup_is_off(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);

        $user = User::create();
        $order = Order::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();

        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
    }

    public function test_a_soft_delete_still_cleans_up_when_only_force_delete_cleanup_is_off(): void
    {
        config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);

        $user = User::create();
        $order = SoftOrder::create();
        $user->notify((new DependentNotification)->dependsOn($order));

        $order->delete();

        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_models_without_the_trait_follow_force_delete_cleanup_with_all_models(): void
    {
        config([
            'pharaonic.notification-dependencies.all_models' => true,
            'pharaonic.notification-dependencies.cleanup_on_force_delete' => false,
        ]);

        $dependency = User::create();
        User::create()->notify((new DependentNotification)->dependsOn($dependency));

        $dependency->delete();

        $this->assertSame(1, $this->notificationCount());
    }
}
