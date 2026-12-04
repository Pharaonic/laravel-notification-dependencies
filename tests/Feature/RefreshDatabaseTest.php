<?php

declare(strict_types=1);

/*
 * An application's tests that use RefreshDatabase run inside a transaction
 * that is never committed. It does not count as the outermost one, so
 * Event::fake() sees the events.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\RefreshesTestDatabase;

uses(RefreshesTestDatabase::class);

beforeEach(function () {
    Event::fake([DependentNotificationsDeleted::class]);
});

test('a deletion dispatches at once', function () {
    $this->assertSame(1, DB::transactionLevel());
    $order = refreshedOrderWithNotification();

    $order->delete();

    $this->assertSame(0, $this->notificationCount());
    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('the tests own transaction dispatches when it commits', function () {
    $order = refreshedOrderWithNotification();

    DB::beginTransaction();
    $order->delete();
    Event::assertNotDispatched(DependentNotificationsDeleted::class);

    DB::commit();
    Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
});

test('a rolled back transaction dispatches nothing', function () {
    $order = refreshedOrderWithNotification();

    DB::beginTransaction();
    $order->delete();
    DB::rollBack();

    $this->assertSame(1, $this->notificationCount());
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

test('an inner commit followed by an outer rollback dispatches nothing', function () {
    $order = refreshedOrderWithNotification();

    DB::beginTransaction();
    DB::transaction(function () use ($order) {
        $order->delete();
    });
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
    DB::rollBack();

    $this->assertSame(1, $this->notificationCount());
    Event::assertNotDispatched(DependentNotificationsDeleted::class);
});

function refreshedOrderWithNotification(): Order
{
    $order = Order::create();
    User::create()->notify((new DependentNotification)->dependsOn($order));

    return $order;
}
