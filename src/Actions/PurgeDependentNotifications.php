<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;
use Pharaonic\Laravel\NotificationDependencies\Support\EventSwitch;
use Pharaonic\Laravel\NotificationDependencies\Support\NotificationDependenciesManager as Manager;

/**
 * Deletes every database notification that depends on a deleted model, when
 * cleanup_on_soft_delete or cleanup_on_force_delete covers the deletion:
 * one indexed lookup, then set-based deletes in batches, without loading
 * any notification. Dispatches DependentNotificationsDeleted once, after the
 * outermost transaction on the notifications connection commits.
 *
 * @internal
 */
final class PurgeDependentNotifications
{
    public function __invoke(Model $model): void
    {
        if (! Manager::cleansUpAfter($model)) {
            return;
        }

        $identity = Manager::identityOf($model);

        if ($identity === null) {
            return;
        }

        $notification = Manager::notificationModel();
        $deleted = [];

        do {
            $found = Manager::constrain(Manager::table($notification), $identity)
                ->limit(Manager::BATCH_SIZE)
                ->pluck('notification_id');

            $ids = [];

            foreach ($found as $id) {
                if (is_string($id) || is_int($id)) {
                    $ids[] = (string) $id;
                }
            }

            if ($ids === []) {
                break;
            }

            $notification->getConnection()->transaction(function () use ($notification, $ids) {
                Manager::discard($notification, $ids);
            });

            array_push($deleted, ...$ids);
        } while (count($found) === Manager::BATCH_SIZE);

        if ($deleted !== [] && EventSwitch::enabled()) {
            Manager::transactions()->afterCommit($notification->getConnection(), function () use ($model, $deleted) {
                Event::dispatch(new DependentNotificationsDeleted($model, $deleted));
            });
        }
    }
}
