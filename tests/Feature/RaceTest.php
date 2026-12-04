<?php

declare(strict_types=1);

/*
 * A dependency changed by another process while a notification is linked to
 * it, on a real database server.
 */

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

const RACE_HOLD_MS = 1500;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Needs a database server: set DEPENDENCIES_DB.');
    }
});

test('a dependency deleted by a concurrent transaction discards the notification', function () {
    $user = User::create();
    $order = Order::create();

    $process = holdRowChange('delete', (int) $order->getKey());
    $started = microtime(true);

    $user->notify((new DependentNotification)->dependsOn($order));

    $waited = microtime(true) - $started;
    finishRowChange($process);

    $this->assertGreaterThanOrEqual(0.75, $waited, 'Linking did not wait for the concurrent delete.');
    $this->assertSame(0, $this->notificationCount());
    $this->assertSame(0, $this->dependencyCount());
});

test('a dependency updated by a concurrent transaction keeps the notification', function () {
    $user = User::create();
    $order = Order::create();

    $process = holdRowChange('update', (int) $order->getKey());

    $user->notify((new DependentNotification)->dependsOn($order));

    finishRowChange($process);

    $this->assertSame(1, $this->notificationCount());
    $this->assertSame(1, $this->dependencyCount());
});

/**
 * Start a process that changes the row and holds its transaction open,
 * and wait until the change is made.
 *
 * @return array{0: resource, 1: array<int, resource>}
 */
function holdRowChange(string $action, int $id): array
{
    $config = TestCase::connection();
    $dsn = sprintf('%s:host=%s;port=%s;dbname=%s', $config['driver'], $config['host'], $config['port'], $config['database']);

    $env = array_merge(getenv(), [
        'RACE_DSN' => $dsn,
        'RACE_USERNAME' => (string) $config['username'],
        'RACE_PASSWORD' => (string) $config['password'],
        'RACE_TABLE' => 'orders',
        'RACE_ACTION' => $action,
        'RACE_ID' => (string) $id,
        'RACE_HOLD_MS' => (string) RACE_HOLD_MS,
    ]);

    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__).'/Fixtures/Processes/hold-row-change.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        $env
    );

    if (! is_resource($process)) {
        throw new RuntimeException('The concurrent process did not start.');
    }

    $line = fgets($pipes[1]);

    if ($line !== "changed\n") {
        throw new RuntimeException('The concurrent process failed: '.(string) $line.stream_get_contents($pipes[2]));
    }

    return [$process, $pipes];
}

/**
 * @param  array{0: resource, 1: array<int, resource>}  $process
 */
function finishRowChange(array $process): void
{
    [$handle, $pipes] = $process;
    $output = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);

    foreach ($pipes as $pipe) {
        fclose($pipe);
    }

    if (proc_close($handle) !== 0 || ! str_contains($output, 'committed')) {
        throw new RuntimeException('The concurrent process failed: '.$output.$errors);
    }
}
