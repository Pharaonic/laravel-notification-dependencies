<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

/**
 * MariaDB 11.6+ with innodb_snapshot_isolation fails a locking read of a row
 * changed after the snapshot with error 1020 and rolls back the whole
 * transaction.
 */
class RecordChangedTest extends TestCase
{
    /**
     * How many locked reads failLockedChecks() failed.
     */
    private int $failedChecks = 0;

    public function test_outside_a_transaction_the_link_is_retried(): void
    {
        $this->failLockedChecks(1);

        User::create()->notify((new DependentNotification)->dependsOn(Order::create()));

        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
        $this->assertSame(1, $this->failedChecks);
    }

    public function test_the_link_succeeds_on_its_fifth_run(): void
    {
        $this->failLockedChecks(4);

        User::create()->notify((new DependentNotification)->dependsOn(Order::create()));

        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
        $this->assertSame(4, $this->failedChecks);
    }

    public function test_a_fifth_failure_is_rethrown_and_removes_the_notification(): void
    {
        $this->failLockedChecks(6);

        try {
            User::create()->notify((new DependentNotification)->dependsOn(Order::create()));
            $this->fail('The fifth failure was swallowed.');
        } catch (QueryException $e) {
            $this->assertSame(1020, $this->driverCode($e));
        }

        $this->assertSame(5, $this->failedChecks, 'Five runs share one budget.');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_inside_a_caller_transaction_it_is_rethrown_and_the_transaction_is_closed(): void
    {
        $user = User::create();
        $order = Order::create();
        $this->failLockedChecks(1);

        DB::beginTransaction();

        try {
            $user->notify((new DependentNotification)->dependsOn($order));
            $this->fail('The failure was retried inside the caller\'s transaction.');
        } catch (QueryException $e) {
            $this->assertSame(1020, $this->driverCode($e));
        }

        // MariaDB rolled the caller's transaction back; so did the connection.
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_the_error_is_classified_from_the_driver_code_never_from_the_message(): void
    {
        // The exception message carries the bindings, so a morph type that
        // reads like MariaDB's error must not make another error retried.
        $alias = 'Record has changed since last read (1020)';
        Relation::morphMap([$alias => Order::class]);
        $user = User::create();
        $order = Order::create();

        $inserts = 0;
        DB::listen(function (QueryExecuted $query) use (&$inserts) {
            if (Str::startsWith(strtolower($query->sql), 'insert') && Str::contains($query->sql, $this->dependencyTable())) {
                $inserts++;

                throw $this->queryException($query, ['HY000', 2006, 'MySQL server has gone away']);
            }
        });

        try {
            $user->notify((new DependentNotification)->dependsOn($order));
            $this->fail('The failure was swallowed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($alias, $e->getMessage());
            $this->assertSame(2006, $this->driverCode($e));
        }

        $this->assertSame(1, $inserts);
        $this->assertSame(0, $this->notificationCount());
    }

    public function test_a_real_mariadb_snapshot_conflict_closes_the_caller_transaction(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql'
            || ! Str::contains((string) $connection->selectOne('select version() as v')->v, 'MariaDB')
            || (int) $connection->selectOne('select @@innodb_snapshot_isolation as v')->v !== 1) {
            $this->markTestSkipped('Needs MariaDB 11.6+ with innodb_snapshot_isolation.');
        }

        config(['database.connections.concurrent' => TestCase::connection()]);
        $user = User::create();
        $order = Order::create();

        DB::beginTransaction();
        Order::query()->whereKey($order->getKey())->first();

        DB::connection('concurrent')->table('orders')->where('id', $order->getKey())->update(['name' => 'changed']);

        try {
            $user->notify((new DependentNotification)->dependsOn($order));
            $this->fail('MariaDB accepted a locking read of a changed row.');
        } catch (QueryException $e) {
            $this->assertSame(1020, $this->driverCode($e));
        }

        $this->assertSame(0, DB::transactionLevel());
        DB::rollBack();

        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
        $this->assertSame('changed', Order::query()->whereKey($order->getKey())->value('name'));

        DB::disconnect('concurrent');
    }

    /**
     * Fail the locked read of the dependency rows the next $times times.
     */
    private function failLockedChecks(int $times): void
    {
        $linked = false;

        DB::listen(function (QueryExecuted $query) use (&$times, &$linked) {
            $sql = strtolower($query->sql);

            if (Str::startsWith($sql, 'insert') && Str::contains($sql, $this->dependencyTable())) {
                $linked = true;
            }

            if ($linked && $times > 0 && Str::startsWith($sql, 'select') && Str::contains($sql, 'orders')) {
                $times--;
                $this->failedChecks++;
                $linked = false;

                throw $this->queryException($query, ['HY000', 1020, 'Record has changed since last read in table \'orders\'']);
            }
        });
    }

    /**
     * @param  array{0: string, 1: int, 2: string}  $errorInfo
     */
    private function queryException(QueryExecuted $query, array $errorInfo): QueryException
    {
        $previous = new PDOException('SQLSTATE['.$errorInfo[0].']: General error: '.$errorInfo[1].' '.$errorInfo[2]);
        $previous->errorInfo = $errorInfo;

        return new QueryException($query->sql, $query->bindings, $previous);
    }

    private function driverCode(QueryException $e): ?int
    {
        $previous = $e->getPrevious();

        return $previous instanceof PDOException && is_array($previous->errorInfo) && is_int($previous->errorInfo[1] ?? null)
            ? $previous->errorInfo[1]
            : null;
    }
}
