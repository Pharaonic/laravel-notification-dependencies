## Configuration

The defaults work without publishing anything. After `vendor:publish --tag=notification-dependencies-config`, the options live in `config/pharaonic/notification-dependencies.php` and are read under the `pharaonic.notification-dependencies` key.

```php title="config/pharaonic/notification-dependencies.php"
return [
    'table' => 'notification_dependencies',

    'events' => true,

    'all_models' => false,

    'cleanup_on_soft_delete' => true,

    'cleanup_on_force_delete' => true,
];
```

### Options

| Key | Default | Description |
| --- | --- | --- |
| `table` | `notification_dependencies` | The dependency table the migration creates and every query uses. |
| `events` | `true` | When `true`, deleting a dependency's notifications dispatches `DependentNotificationsDeleted` after the commit. |
| `all_models` | `false` | When `true`, any saved Eloquent model can be a dependency, without `HasDependentNotifications`. |
| `cleanup_on_soft_delete` | `true` | When `true`, soft deleting a dependency deletes its notifications. When `false`, they stay until the model is permanently deleted. |
| `cleanup_on_force_delete` | `true` | When `true`, permanently deleting a dependency (`forceDelete()`, or `delete()` without `SoftDeletes`) deletes its notifications. When `false`, they stay. |

### table

The migration creates the table with this name, and `NotificationDependency` maps to it. Set it before migrating: changing it after the migration ran does not rename the existing table.

### events

Deleting a dependency's notifications dispatches `DependentNotificationsDeleted`, after the transaction commits. Set it to `false` to dispatch none, or suppress them for one call with `withoutDependentNotificationEvents()`. See [Events](#events).

### all_models

By default, a notification can only depend on models that use `HasDependentNotifications`, and only their deletions are checked. Turn `all_models` on to accept any model, such as a model from another package you can't edit:

```php title="config/pharaonic/notification-dependencies.php"
'all_models' => true,
```

:::warning Performance
With `all_models` on, every Eloquent model deletion in the application runs one indexed lookup on the dependency table. Models that use `HasDependentNotifications` are still cleaned up once, through their own event, and only they have the `dependentNotifications()` relation.
:::

The setting is read on every use, so changing it at runtime (in a test, for example) applies to `dependsOn()` and to deletions alike.

### cleanup_on_soft_delete

By default, soft deleting a dependency deletes its notifications, and restoring it does not bring them back. Set it to `false` to keep them until the model is permanently deleted:

```php title="config/pharaonic/notification-dependencies.php"
'cleanup_on_soft_delete' => false,
```

:::note Why the default is `true`
Pharaonic packages usually keep related data on a soft delete. This package exists to remove notifications about records that are gone, so it deletes them on a soft delete by default, as it always has.
:::

`delete_on_soft_delete`, the former name of this option, still works: when your published config sets it, its value is used and `cleanup_on_soft_delete` is ignored. Rename the key to `cleanup_on_soft_delete` to use the new name.

See [Soft Deletes](#soft-deletes) for the details.

### cleanup_on_force_delete

By default, permanently deleting a dependency deletes its notifications: `forceDelete()`, or `delete()` on a model without `SoftDeletes`. Set it to `false` to keep them, for example while you archive them yourself:

```php title="config/pharaonic/notification-dependencies.php"
'cleanup_on_force_delete' => false,
```

Kept notifications stay linked, so a later cleanup can still find them through `NotificationDependency::whereDependable()`. This option does not change sending: a notification whose dependency no longer exists is still not sent.
