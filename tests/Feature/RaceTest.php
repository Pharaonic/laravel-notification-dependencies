<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\User;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;
use RuntimeException;

/**
 * A dependency changed by another process while a notification is linked to
 * it, on a real database server.
 */
class RaceTest extends TestCase
{
    private const HOLD_MS = 1500;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('Needs a database server: set DEPENDENCIES_DB.');
        }
    }

    public function test_a_dependency_deleted_by_a_concurrent_transaction_discards_the_notification(): void
    {
        $user = User::create();
        $order = Order::create();

        $process = $this->holdRowChange('delete', (int) $order->getKey());
        $started = microtime(true);

        $user->notify((new DependentNotification)->dependsOn($order));

        $waited = microtime(true) - $started;
        $this->finish($process);

        $this->assertGreaterThanOrEqual(0.75, $waited, 'Linking did not wait for the concurrent delete.');
        $this->assertSame(0, $this->notificationCount());
        $this->assertSame(0, $this->dependencyCount());
    }

    public function test_a_dependency_updated_by_a_concurrent_transaction_keeps_the_notification(): void
    {
        $user = User::create();
        $order = Order::create();

        $process = $this->holdRowChange('update', (int) $order->getKey());

        $user->notify((new DependentNotification)->dependsOn($order));

        $this->finish($process);

        $this->assertSame(1, $this->notificationCount());
        $this->assertSame(1, $this->dependencyCount());
    }

    /**
     * Start a process that changes the row and holds its transaction open,
     * and wait until the change is made.
     *
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function holdRowChange(string $action, int $id): array
    {
        $config = TestCase::connection();
        $dsn = $config['driver'] === 'pgsql'
            ? sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database'])
            : sprintf('mysql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']);

        $env = array_merge(getenv(), [
            'RACE_DSN' => $dsn,
            'RACE_USERNAME' => (string) $config['username'],
            'RACE_PASSWORD' => (string) $config['password'],
            'RACE_TABLE' => 'orders',
            'RACE_ACTION' => $action,
            'RACE_ID' => (string) $id,
            'RACE_HOLD_MS' => (string) self::HOLD_MS,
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
    private function finish(array $process): void
    {
        [$handle, $pipes] = $process;
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        $this->assertSame(0, proc_close($handle), (string) $errors);
        $this->assertStringContainsString('committed', (string) $output);
    }
}
