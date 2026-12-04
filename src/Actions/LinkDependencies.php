<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\DatabaseNotification;
use InvalidArgumentException;
use PDOException;
use Pharaonic\Laravel\NotificationDependencies\Support\MessageTranslator;
use Pharaonic\Laravel\NotificationDependencies\Support\NotificationDependenciesManager as Manager;
use Throwable;

/**
 * Links a stored database notification to its dependencies.
 *
 * The links are inserted first, then the dependency rows are read with a
 * lock. A concurrent deletion either commits before that read, so the check
 * sees the dependency gone, or waits for this transaction to commit, so its
 * cleanup sees the links. When a dependency is already gone, the
 * notification is deleted. When anything fails, the notification and its
 * links are deleted and the exception is rethrown.
 *
 * @internal
 *
 * @phpstan-import-type Identity from Manager
 */
final class LinkDependencies
{
    /**
     * The most runs of link() when MariaDB keeps refusing the locked read.
     */
    private const ATTEMPTS = 5;

    /**
     * @param  array<string, Identity>  $identities
     */
    public function __invoke(Model $notification, array $identities): void
    {
        if (! Manager::isOnNotificationConnection($notification)) {
            // Nothing was linked yet, and that connection may not even have
            // the dependency table: only the notification row is removed.
            $notification->getConnection()->table($notification->getTable())
                ->where($notification->getKeyName(), Manager::idOf($notification))
                ->delete();

            throw new InvalidArgumentException(MessageTranslator::get('notification_on_other_connection', [
                'connection' => (string) $notification->getConnection()->getName(),
                'expected' => (string) Manager::notificationModel()->getConnection()->getName(),
                'class' => DatabaseNotification::class,
            ]));
        }

        $outsideTransaction = $notification->getConnection()->transactionLevel() === 0;

        try {
            for ($run = 1; ; $run++) {
                try {
                    $this->link($notification, $identities);

                    return;
                } catch (QueryException $e) {
                    // Outside a caller's transaction, MariaDB's error 1020 (see
                    // link()) is retried with a fresh snapshot, up to ATTEMPTS
                    // runs in all, after a short, growing, jittered pause so
                    // racing writers stop colliding; the links are inserted
                    // again, idempotently. Inside one, the snapshot and the
                    // transaction were the caller's, so the error is rethrown.
                    if (! $outsideTransaction || ! self::recordChangedSinceRead($e) || $run >= self::ATTEMPTS) {
                        throw $e;
                    }

                    usleep(random_int(5000, 20000) * $run);
                }
            }
        } catch (Throwable $e) {
            Manager::discardNotification($notification);

            throw $e;
        }
    }

    /**
     * Insert the links, then read the dependency rows for update: a
     * dependency that is already gone deletes the notification.
     *
     * MariaDB 11.6+ with innodb_snapshot_isolation refuses a locking read of
     * a row changed after the transaction's snapshot (error 1020, "Record has
     * changed since last read") and rolls back the whole transaction, a
     * caller's included. Laravel would then try to roll back to a savepoint
     * that no longer exists and hide the error, so the connection is rolled
     * back to level 0, matching the database, and the error is rethrown.
     *
     * @param  array<string, Identity>  $identities
     */
    private function link(Model $notification, array $identities): void
    {
        $connection = $notification->getConnection();
        $connection->beginTransaction();

        try {
            $id = Manager::idOf($notification);

            $this->insert($notification, $id, $identities);

            if (! Manager::dependenciesExist($identities, true)) {
                Manager::discard($notification, [$id]);
            }
        } catch (Throwable $e) {
            $connection->rollBack($e instanceof QueryException && self::recordChangedSinceRead($e) ? 0 : null);

            throw $e;
        }

        $connection->commit();
    }

    /**
     * MariaDB's "Record has changed since last read" (error 1020), from the
     * driver's error code only: the exception message also carries the
     * query's bindings, which are application data.
     */
    private static function recordChangedSinceRead(QueryException $e): bool
    {
        $previous = $e->getPrevious();

        return $previous instanceof PDOException
            && is_array($previous->errorInfo)
            && ($previous->errorInfo[1] ?? null) === 1020;
    }

    /**
     * Insert the links; a link that already exists is left alone.
     *
     * @param  array<string, Identity>  $identities
     */
    private function insert(Model $notification, string $id, array $identities): void
    {
        $now = $notification->freshTimestampString();
        $rows = [];

        foreach ($identities as $identity) {
            $rows[] = [
                'notification_id' => $id,
                'dependable_type' => $identity['type'],
                'dependable_id' => $identity['key'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, Manager::BATCH_SIZE) as $chunk) {
            Manager::table($notification)->insertOrIgnore($chunk);
        }
    }
}
