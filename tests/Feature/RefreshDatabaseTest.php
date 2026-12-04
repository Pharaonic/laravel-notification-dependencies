<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

/**
 * An application's tests that use RefreshDatabase run inside a transaction
 * that is never committed. It does not count as the outermost one, so
 * Event::fake() sees the events.
 */
class RefreshDatabaseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The package's schema, then the test transaction exactly as
     * RefreshDatabase opens it.
     */
    public function refreshDatabase(): void
    {
        parent::freshDatabase();

        $this->beginDatabaseTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([DependentNotificationsDeleted::class]);
    }

    public function test_a_deletion_dispatches_at_once(): void
    {
        $this->assertSame(1, DB::transactionLevel());
        $order = $this->orderWithNotification();

        $order->delete();

        $this->assertSame(0, $this->notificationCount());
        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_the_tests_own_transaction_dispatches_when_it_commits(): void
    {
        $order = $this->orderWithNotification();

        DB::beginTransaction();
        $order->delete();
        Event::assertNotDispatched(DependentNotificationsDeleted::class);

        DB::commit();
        Event::assertDispatchedTimes(DependentNotificationsDeleted::class, 1);
    }

    public function test_a_rolled_back_transaction_dispatches_nothing(): void
    {
        $order = $this->orderWithNotification();

        DB::beginTransaction();
        $order->delete();
        DB::rollBack();

        $this->assertSame(1, $this->notificationCount());
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    public function test_an_inner_commit_followed_by_an_outer_rollback_dispatches_nothing(): void
    {
        $order = $this->orderWithNotification();

        DB::beginTransaction();
        DB::transaction(function () use ($order) {
            $order->delete();
        });
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
        DB::rollBack();

        $this->assertSame(1, $this->notificationCount());
        Event::assertNotDispatched(DependentNotificationsDeleted::class);
    }

    /**
     * Already done by refreshDatabase(), so setUp() does not wipe the
     * database inside the test transaction.
     */
    protected function freshDatabase(): void
    {
    }

    private function orderWithNotification(): Order
    {
        $order = Order::create();
        User::create()->notify((new DependentNotification)->dependsOn($order));

        return $order;
    }
}
