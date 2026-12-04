<?php

declare(strict_types=1);

use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\QueuedNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\SoftOrder;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;

test('a soft delete deletes the notification by default', function () {
    $this->assertTrue(config('pharaonic.notification-dependencies.cleanup_on_soft_delete'));
    $this->assertTrue(config('pharaonic.notification-dependencies.cleanup_on_force_delete'));
    $this->assertNull(config('pharaonic.notification-dependencies.delete_on_soft_delete'));

    $user = User::create();
    $order = SoftOrder::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->delete();

    $this->assertTrue($order->trashed());
    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('a soft delete keeps the notification until force delete when disabled', function () {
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
});

test('force deleting a model that was never soft deleted', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);

    $user = User::create();
    $order = SoftOrder::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->forceDelete();

    $this->assertSame(0, $this->notificationCount());
});

test('a soft deleted model can be a dependency when soft deletes do not invalidate', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_soft_delete' => false]);

    $user = User::create();
    $order = SoftOrder::create();
    $order->delete();

    $user->notify(new QueuedNotification($order));

    $this->assertSame(1, $this->notificationCount());
    $this->assertSame(1, $this->dependencyCount());
});

test('a soft deleted dependency discards the notification by default', function () {
    $user = User::create();
    $order = SoftOrder::create();
    $order->delete();

    $user->notify(new QueuedNotification($order));

    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('the former delete_on_soft_delete name still keeps them', function () {
    config(['pharaonic.notification-dependencies.delete_on_soft_delete' => false]);

    $user = User::create();
    $order = SoftOrder::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->delete();
    $this->assertSame(1, $this->notificationCount());

    $order->forceDelete();
    $this->assertSame(0, $this->notificationCount());
});

test('the former name wins while a config still sets it', function () {
    config([
        'pharaonic.notification-dependencies.delete_on_soft_delete' => true,
        'pharaonic.notification-dependencies.cleanup_on_soft_delete' => false,
    ]);

    $user = User::create();
    $order = SoftOrder::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->delete();

    $this->assertSame(0, $this->notificationCount());
});

test('a soft deleted model can be a dependency under the former name', function () {
    config(['pharaonic.notification-dependencies.delete_on_soft_delete' => false]);

    $user = User::create();
    $order = SoftOrder::create();
    $order->delete();

    $user->notify(new QueuedNotification($order));

    $this->assertSame(1, $this->notificationCount());
});

test('force delete keeps them when force delete cleanup is off', function () {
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
});

test('a model without soft deletes keeps them when force delete cleanup is off', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);

    $user = User::create();
    $order = Order::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->delete();

    $this->assertSame(1, $this->notificationCount());
    $this->assertSame(1, $this->dependencyCount());
});

test('a soft delete still cleans up when only force delete cleanup is off', function () {
    config(['pharaonic.notification-dependencies.cleanup_on_force_delete' => false]);

    $user = User::create();
    $order = SoftOrder::create();
    $user->notify((new DependentNotification)->dependsOn($order));

    $order->delete();

    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('models without the trait follow force delete cleanup with all models', function () {
    config([
        'pharaonic.notification-dependencies.all_models' => true,
        'pharaonic.notification-dependencies.cleanup_on_force_delete' => false,
    ]);

    $dependency = User::create();
    User::create()->notify((new DependentNotification)->dependsOn($dependency));

    $dependency->delete();

    $this->assertSame(1, $this->notificationCount());
});
