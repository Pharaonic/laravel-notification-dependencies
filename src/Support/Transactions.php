<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Callbacks that run once the outermost transaction commits, and are dropped
 * when the level they were registered at rolls back. Laravel's own
 * after-commit callbacks are not used, so every line of the package waits
 * for the same commit.
 *
 * Laravel lowers the transaction level without an event when a commit fails, so
 * an entry above the level a transaction ends at is treated as rolled back
 * before anything else runs: it never reaches a later, unrelated commit.
 *
 * A transaction opened without a TransactionBeginning event does not count:
 * RefreshDatabase opens its test transaction that way and never commits it.
 * The lowest transactions that began unannounced are treated as outside any
 * transaction, so an application's tests see the callbacks run when their
 * own outermost transaction commits, or at once.
 *
 * @internal
 */
final class Transactions
{
    /**
     * @var array<string, array<int, array{level: int, commit: Closure}>>
     */
    private array $pending = [];

    /**
     * The levels whose transaction began with a TransactionBeginning event.
     *
     * @var array<string, array<int, true>>
     */
    private array $announced = [];

    /**
     * Run the callback after the transaction commits, or now when none is open.
     */
    public function afterCommit(ConnectionInterface $connection, Closure $callback): void
    {
        $name = self::name($connection);
        $level = $connection->transactionLevel();
        $this->forgetAbove($name, $level);

        if ($level <= $this->outside($name, $level)) {
            $this->discardAbove($name, $level);
            $callback();

            return;
        }

        $this->push($connection, $callback);
    }

    /**
     * A transaction beginning at a level means the earlier ones at that level or above have ended.
     */
    public function began(TransactionBeginning $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        $this->discardAbove($name, $level - 1);
        $this->forgetAbove($name, $level - 1);
        $this->announced[$name][$level] = true;
    }

    public function committed(TransactionCommitted $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        // The transaction that committed was at $level + 1; anything above it ended unnoticed.
        $this->discardAbove($name, $level + 1);
        $this->forgetAbove($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        if ($level > $this->outside($name, $level)) {
            foreach ($this->pending[$name] as $index => $entry) {
                $this->pending[$name][$index]['level'] = min($entry['level'], $level);
            }

            return;
        }

        $entries = $this->pending[$name];
        unset($this->pending[$name]);

        foreach ($entries as $entry) {
            ($entry['commit'])();
        }
    }

    public function rolledBack(TransactionRolledBack $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();
        $this->forgetAbove($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        $this->discardAbove($name, $level);
    }

    /**
     * Drop the entries registered above a level: their transaction rolled back.
     */
    private function discardAbove(string $name, int $level): void
    {
        if (! isset($this->pending[$name])) {
            return;
        }

        $kept = [];

        foreach ($this->pending[$name] as $entry) {
            if ($entry['level'] <= $level) {
                $kept[] = $entry;
            }
        }

        if ($kept === []) {
            unset($this->pending[$name]);
        } else {
            $this->pending[$name] = $kept;
        }
    }

    /**
     * The level that counts as outside any transaction: how many of the
     * lowest open levels began without an event, such as a test's
     * RefreshDatabase transaction.
     */
    private function outside(string $name, int $level): int
    {
        $outside = 0;

        while ($outside < $level && ! isset($this->announced[$name][$outside + 1])) {
            $outside++;
        }

        return $outside;
    }

    /**
     * Forget the announced levels above a level: their transaction ended.
     */
    private function forgetAbove(string $name, int $level): void
    {
        if (! isset($this->announced[$name])) {
            return;
        }

        foreach (array_keys($this->announced[$name]) as $announced) {
            if ($announced > $level) {
                unset($this->announced[$name][$announced]);
            }
        }

        if ($this->announced[$name] === []) {
            unset($this->announced[$name]);
        }
    }

    private function push(ConnectionInterface $connection, Closure $commit): void
    {
        $name = self::name($connection);
        $this->discardAbove($name, $connection->transactionLevel());

        $this->pending[$name][] = [
            'level' => $connection->transactionLevel(),
            'commit' => $commit,
        ];
    }

    private static function name(ConnectionInterface $connection): string
    {
        return $connection instanceof Connection ? (string) $connection->getName() : '';
    }
}
