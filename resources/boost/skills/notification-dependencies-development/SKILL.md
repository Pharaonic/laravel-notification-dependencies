---
name: notification-dependencies-development
description: Attach Laravel database notifications to Eloquent models with pharaonic/laravel-notification-dependencies, covering HasDependencies, HasDependentNotifications, dependsOn(), dependencies(), the dependentNotifications() relation, the NotificationDependency model, soft and permanent delete cleanup, queued notifications, the DependentNotificationsDeleted event and configuration. Use when a notification should disappear once the record it is about is deleted, or when querying or testing that cleanup.
---

# Laravel Notification Dependencies Development

## When to use this skill

Use this skill when a stored database notification is about one or more Eloquent models (an order, a comment, a friend request) and must be deleted, for every recipient, as soon as any of them is deleted; or when querying, testing or configuring that behavior.

## Setup

- Laravel's `notifications` table must exist first (`php artisan notifications:table` or `make:notifications-table`, then `migrate`).
- `composer require pharaonic/laravel-notification-dependencies`. The provider is auto-discovered.
- `php artisan vendor:publish --tag=notification-dependencies-migrations`, then `php artisan migrate`. The copy is dated now, so it runs after the `notifications` migration on a fresh database. Until a copy is published, the package runs its own migration.
- Optional config: `php artisan vendor:publish --tag=notification-dependencies-config` creates `config/pharaonic/notification-dependencies.php`, read under `pharaonic.notification-dependencies`.
- Optional translations: `--tag=notification-dependencies-translations` (English and Arabic exception messages, `notification-dependencies::messages`).

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `table` | `notification_dependencies` | The dependency table. Set it before migrating. |
| `events` | `true` | Dispatch `DependentNotificationsDeleted`. |
| `all_models` | `false` | Any saved model can be a dependency without `HasDependentNotifications`, at the cost of one indexed lookup on every model deletion. |
| `cleanup_on_soft_delete` | `true` | A soft delete deletes the notifications, and a soft-deleted model counts as gone. `false` keeps them until a permanent delete. |
| `cleanup_on_force_delete` | `true` | `forceDelete()`, or `delete()` on a model without `SoftDeletes`, deletes the notifications. |

`delete_on_soft_delete` is the former name of `cleanup_on_soft_delete`; while a config sets it, its value wins. Every option is read on each use, so `config([...])` in a test applies at once.

## Features

### Dependable models

```php
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependentNotifications;

class Order extends Model
{
    use HasDependentNotifications;
}
```

- `$model->dependentNotifications()`: a `MorphToMany` of `Illuminate\Notifications\DatabaseNotification` through the dependency table. Eager load, count and filter it like any relation (`with()`, `withCount()`, `whereHas()`). Only models with the trait have it.
- `Model::withoutDependentNotificationEvents(callable $callback)`: run the callback without dispatching `DependentNotificationsDeleted`, on any model; returns the callback's result. Not `withoutEvents()`, which silences every Eloquent event.

### Notifications with dependencies

```php
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependencies;

class OrderCommented extends Notification
{
    use HasDependencies;

    public function __construct(public Comment $comment) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    // Always depends on these, in addition to dependsOn().
    public function dependencies(): array
    {
        return [$this->comment];
    }
}

$user->notify((new OrderCommented($comment))->dependsOn($order));
Notification::send($order->watchers, (new OrderCommented($comment))->dependsOn($order));
```

- `dependsOn(Model ...$models): static` adds dependencies; repeated calls add to the set, duplicates are ignored. It throws `InvalidArgumentException` at once for a model without the trait (unless `all_models`), an unsaved model, a key that is not an integer or non-empty string, or a key or morph type longer than 191 characters.
- `dependencies(): array` returns models; an invalid value throws when the notification is sent.
- A notification is deleted when **any** of its dependencies is deleted. Each recipient's row has its own links.
- Before each channel sends, every dependency is checked; when one is gone, no channel sends it (no mail, no broadcast, no row).

### Queued notifications

`dependsOn()` keeps only each model's type, key, class and connection, so a `ShouldQueue` notification carries no models. Call it in the constructor when the notification does not need the models themselves. A dependency deleted while the job waits cancels the notification on every channel.

### NotificationDependency model

`Pharaonic\Laravel\NotificationDependencies\Models\NotificationDependency` maps the table (`notification_id`, `dependable_type`, `dependable_id`) with `notification()`, `dependable()` and the scope `whereDependable(Model $model)`. Use it for models without the trait under `all_models`.

### Event

`Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted` with `$dependency` (the deleted model) and `$notificationIds` (`array<int, string>`), dispatched once per deleted model whose notifications were deleted, after the outermost transaction on the notifications connection commits, or at once outside a transaction.

## Pitfalls

- Bulk deletes (`Order::where(...)->delete()`), raw SQL and database cascades fire no model event, so their notifications stay. Use `->get()->each->delete()`.
- Only the `database` channel is linked, on the default connection of `DatabaseNotification`. A notifiable on another connection makes linking throw `InvalidArgumentException` and its row is deleted.
- Links store the morph type: adding or changing a morph map alias later orphans older links until `dependable_type` is updated.
- `dependable_id` is a string column: integer keys are stored as decimal strings, and string keys compare with the column's collation (case-insensitive on the MySQL and MariaDB defaults).
- The same model class on two connections shares links: deleting `Order #1` on one deletes the notifications of `Order #1` on the other.
- With the default `cleanup_on_soft_delete`, restoring a model does not restore its notifications.

## Testing

- Use `Event::fake([DependentNotificationsDeleted::class])`, not a bare `Event::fake()`, which also fakes the model events that trigger the cleanup.
- Tests that use `RefreshDatabase` see the event: the test transaction does not count as the outermost one. Inside the test's own `DB::transaction()`, it waits for that commit and is dropped on rollback.
- Assert cleanup with `$model->dependentNotifications()->count()`, `NotificationDependency::whereDependable($model)->count()` or the `notifications` table.
