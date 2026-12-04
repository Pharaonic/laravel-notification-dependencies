<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * The stored database notifications that depended on a model were deleted
 * because the model was deleted: soft deleted while cleanup_on_soft_delete
 * is true, or permanently deleted while cleanup_on_force_delete is true.
 *
 * Dispatched once per deleted model that had dependent notifications, after
 * the outermost transaction on the notifications connection commits, or at
 * once when none is open. Not dispatched when nothing was deleted, when the
 * deletion rolls back, when the `events` option is false, or inside
 * withoutDependentNotificationEvents().
 */
final class DependentNotificationsDeleted
{
    /**
     * @param  Model  $dependency  the deleted model
     * @param  array<int, string>  $notificationIds  the ids of the deleted notifications
     */
    public function __construct(
        public Model $dependency,
        public array $notificationIds
    ) {
        // Promoted properties only.
    }
}
