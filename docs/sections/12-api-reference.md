## API Reference

Every public name of the package. Classes in `Support`, `Actions`, `Listeners`, and `Relations` are internal.

### HasDependencies

`Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependencies`, for notifications.

| Method | Returns | Description |
| --- | --- | --- |
| `dependsOn(Model ...$models)` | `static` | Adds models the notification depends on. Duplicates are ignored. Throws `InvalidArgumentException` for a model that can't be a dependency. |
| `dependencies()` | `array` | Override to return the models the notification always depends on. Defaults to `[]`. |

### HasDependentNotifications

`Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependentNotifications`, for dependable models.

| Method | Returns | Description |
| --- | --- | --- |
| `dependentNotifications()` | `MorphToMany` | The stored `DatabaseNotification` rows that depend on the model. |
| `withoutDependentNotificationEvents(callable $callback)` (static) | `mixed` | Runs the callback without dispatching `DependentNotificationsDeleted`, on any model, and returns its result. |

Deleting the model deletes those notifications: soft deleting it unless `cleanup_on_soft_delete` is `false`, permanently deleting it unless `cleanup_on_force_delete` is `false`.

### NotificationDependency

`Pharaonic\Laravel\NotificationDependencies\Models\NotificationDependency`

| Member | Type | Description |
| --- | --- | --- |
| `notification()` | `BelongsTo` | The stored database notification. |
| `dependable()` | `MorphTo` | The model the notification depends on. |
| `whereDependable(Model $model)` | scope | Only the links to this model. |
| `DEFAULT_TABLE` | constant | `notification_dependencies`, used when `table` is not set. |
| `notification_id`, `dependable_type`, `dependable_id` | columns | See [NotificationDependency Model](#notification-dependency-model). |

### DependentNotificationsDeleted

`Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted`, dispatched after the commit when deleting a dependency deleted its notifications. See [Events](#events).

| Property | Type | Description |
| --- | --- | --- |
| `dependency` | `Model` | The deleted model. |
| `notificationIds` | `array<int, string>` | The ids of the deleted notifications. |

### Configuration Keys

| Key | Default |
| --- | --- |
| `pharaonic.notification-dependencies.table` | `notification_dependencies` |
| `pharaonic.notification-dependencies.events` | `true` |
| `pharaonic.notification-dependencies.all_models` | `false` |
| `pharaonic.notification-dependencies.cleanup_on_soft_delete` | `true` |
| `pharaonic.notification-dependencies.cleanup_on_force_delete` | `true` |
| `pharaonic.notification-dependencies.delete_on_soft_delete` | not set; the former name of `cleanup_on_soft_delete`, used while a config sets it |

### Publish Tags

| Tag | Publishes |
| --- | --- |
| `notification-dependencies-config` | `config/pharaonic/notification-dependencies.php` |
| `notification-dependencies-migrations` | The migration, to `database/migrations` under the current date (publishing again keeps an existing copy) |
| `notification-dependencies-translations` | The language files, to `lang/vendor/notification-dependencies` (the application's `lang_path()`) |
| `laravel-notification-dependencies` | This package's configuration, migration and language files |
| `pharaonic-config` | The configuration, shared tag with other Pharaonic packages |
| `pharaonic-migrations` | The migration, shared tag with other Pharaonic packages |
| `pharaonic-translations` | The language files, shared tag with other Pharaonic packages |
| `pharaonic` | Configuration, migration and language files, shared tag with other Pharaonic packages |

### Exceptions

| Exception | When |
| --- | --- |
| `InvalidArgumentException` | A dependency doesn't use `HasDependentNotifications` (and `all_models` is off), is unsaved, has no integer or non-empty string key, or has a key or morph type longer than 191 characters. |
| `InvalidArgumentException` | `dependencies()` returns something other than an array of Eloquent models. |
| `InvalidArgumentException` | The notification was stored on another connection than the default one of `DatabaseNotification`. |
| `RuntimeException` | The database channel didn't return the stored notification, so it can't be linked. |
| `RuntimeException` | The migration runs without the `notifications` table, or over another table with the dependency table's name. |
| `Illuminate\Database\QueryException` | On MariaDB 11.6+ with `innodb_snapshot_isolation`, a dependency changed after the caller's transaction read it (error 1020). The transaction is closed. |

Messages are translated: see [Translations](#translations).
