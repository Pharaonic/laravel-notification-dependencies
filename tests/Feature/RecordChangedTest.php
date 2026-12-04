<?php

declare(strict_types=1);

/*
 * MariaDB 11.6+ with innodb_snapshot_isolation fails a locking read of a row
 * changed after the snapshot with error 1020 and rolls back the whole
 * transaction.
 */

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

test('outside a transaction the link is retried', function () {
    $checks = failLockedChecks(1);

    User::create()->notify((new DependentNotification)->dependsOn(Order::create()));

    $this->assertSame(1, $this->notificationCount());
    $this->assertSame(1, $this->dependencyCount());
    $this->assertSame(1, $checks->failed);
});

test('the link succeeds on its fifth run', function () {
    $checks = failLockedChecks(4);

    User::create()->notify((new DependentNotification)->dependsOn(Order::create()));

    $this->assertSame(1, $this->notificationCount());
    $this->assertSame(1, $this->dependencyCount());
    $this->assertSame(4, $checks->failed);
});

test('a fifth failure is rethrown and removes the notification', function () {
    $checks = failLockedChecks(6);

    try {
        User::create()->notify((new DependentNotification)->dependsOn(Order::create()));
        $this->fail('The fifth failure was swallowed.');
    } catch (QueryException $e) {
        $this->assertSame(1020, driverCode($e));
    }

    $this->assertSame(5, $checks->failed, 'Five runs share one budget.');
    $this->assertSame(0, DB::transactionLevel());
    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('inside a caller transaction it is rethrown and the transaction is closed', function () {
    $user = User::create();
    $order = Order::create();
    failLockedChecks(1);

    DB::beginTransaction();

    try {
        $user->notify((new DependentNotification)->dependsOn($order));
        $this->fail('The failure was retried inside the caller\'s transaction.');
    } catch (QueryException $e) {
        $this->assertSame(1020, driverCode($e));
    }

    // MariaDB rolled the caller's transaction back; so did the connection.
    $this->assertSame(0, DB::transactionLevel());
    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('the error is classified from the driver code never from the message', function () {
    // The exception message carries the bindings, so a morph type that
    // reads like MariaDB's error must not make another error retried.
    $alias = 'Record has changed since last read (1020)';
    Relation::morphMap([$alias => Order::class]);
    $user = User::create();
    $order = Order::create();

    $inserts = 0;
    DB::listen(function (QueryExecuted $query) use (&$inserts) {
        if (Str::startsWith(strtolower($query->sql), 'insert') && Str::contains($query->sql, dependencyTable())) {
            $inserts++;

            throw driverQueryException($query, ['HY000', 2006, 'MySQL server has gone away']);
        }
    });

    try {
        $user->notify((new DependentNotification)->dependsOn($order));
        $this->fail('The failure was swallowed.');
    } catch (QueryException $e) {
        $this->assertStringContainsString($alias, $e->getMessage());
        $this->assertSame(2006, driverCode($e));
    }

    $this->assertSame(1, $inserts);
    $this->assertSame(0, $this->notificationCount());
});

test('a real mariadb snapshot conflict closes the caller transaction', function () {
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
        $this->assertSame(1020, driverCode($e));
    }

    $this->assertSame(0, DB::transactionLevel());
    DB::rollBack();

    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
    $this->assertSame('changed', Order::query()->whereKey($order->getKey())->value('name'));

    DB::disconnect('concurrent');
});

/**
 * Fail the locked read of the dependency rows the next $times times. The
 * returned object counts the failures.
 */
function failLockedChecks(int $times): stdClass
{
    $linked = false;
    $checks = new stdClass;
    $checks->failed = 0;

    DB::listen(function (QueryExecuted $query) use (&$times, &$linked, $checks) {
        $sql = strtolower($query->sql);

        if (Str::startsWith($sql, 'insert') && Str::contains($sql, dependencyTable())) {
            $linked = true;
        }

        if ($linked && $times > 0 && Str::startsWith($sql, 'select') && Str::contains($sql, 'orders')) {
            $times--;
            $checks->failed++;
            $linked = false;

            throw driverQueryException($query, ['HY000', 1020, 'Record has changed since last read in table \'orders\'']);
        }
    });

    return $checks;
}

/**
 * @param  array{0: string, 1: int, 2: string}  $errorInfo
 */
function driverQueryException(QueryExecuted $query, array $errorInfo): QueryException
{
    $previous = new PDOException('SQLSTATE['.$errorInfo[0].']: General error: '.$errorInfo[1].' '.$errorInfo[2]);
    $previous->errorInfo = $errorInfo;

    return new QueryException($query->connectionName, $query->sql, $query->bindings, $previous);
}

function driverCode(QueryException $e): ?int
{
    $previous = $e->getPrevious();

    return $previous instanceof PDOException && is_array($previous->errorInfo) && is_int($previous->errorInfo[1] ?? null)
        ? $previous->errorInfo[1]
        : null;
}
