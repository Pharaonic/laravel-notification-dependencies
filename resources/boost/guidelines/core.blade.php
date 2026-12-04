## Laravel Notification Dependencies (pharaonic/laravel-notification-dependencies)

Ties Laravel database notifications to the Eloquent models they are about, and deletes every stored notification that depends on a model when that model is deleted. The `notification-dependencies-development` skill holds the full API; Boost installs skills from Boost 2, which needs Laravel 11 or later.

### Conventions

- Add `Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependentNotifications` to each model a notification can depend on (or turn on `pharaonic.notification-dependencies.all_models`), and `Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependencies` to the notification.
- Name dependencies with `dependsOn(...$models)` when sending, or return them from `dependencies(): array` in the notification. Only saved models with an integer or non-empty string key qualify; anything else throws `InvalidArgumentException`.
- Only rows stored by the `database` channel, on `DatabaseNotification`'s default connection, are linked and deleted. A notification whose dependency is already gone is not sent on any channel.
- Cleanup runs on the model's `deleted` event: query builder deletes, raw SQL and cascades are not seen. Delete models one by one when their notifications must go.
- A soft delete deletes the notifications by default (`cleanup_on_soft_delete`, formerly `delete_on_soft_delete`); a permanent delete too (`cleanup_on_force_delete`). Restoring a model does not bring them back.
- `DependentNotificationsDeleted` is dispatched after the outermost commit, never for a rollback. Turn it off with the `events` option, or for one call with `Model::withoutDependentNotificationEvents(fn () => ...)`.

### Main features

@verbatim
<code-snippet name="Send a notification that depends on models" lang="php">
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependencies;
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependentNotifications;

class Order extends Model
{
    use HasDependentNotifications;
}

class OrderCommented extends Notification
{
    use HasDependencies;
}

$user->notify((new OrderCommented)->dependsOn($order, $comment));

$comment->delete(); // the stored notification is deleted, for every recipient
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Query the dependent notifications" lang="php">
$order->dependentNotifications()->whereNull('read_at')->count();
Order::withCount('dependentNotifications')->get();
NotificationDependency::whereDependable($order)->count();
</code-snippet>
@endverbatim
