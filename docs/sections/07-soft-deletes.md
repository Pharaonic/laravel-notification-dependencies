## Soft Deletes

A dependency that uses `SoftDeletes` follows the [`cleanup_on_soft_delete`](#configuration) setting when it is soft deleted, and [`cleanup_on_force_delete`](#configuration) when it is force deleted.

### Default: Soft Delete Removes the Notifications

```php
$order->delete();      // soft delete: the dependent notifications are deleted
$order->trashed();     // true
```

A model that is already soft deleted can't be a dependency in this mode: a notification that depends on it is deleted right after it is stored.

### Keep Them Until Force Delete

```php title="config/pharaonic/notification-dependencies.php"
'cleanup_on_soft_delete' => false,
```

```php
$order->delete();       // soft delete: the notifications stay
$order->restore();      // still there
$order->forceDelete();  // now they are deleted
```

In this mode a soft-deleted model still counts as existing, so a new notification can depend on it.

:::warning Restoring does not bring them back
With the default setting, restoring a soft-deleted model does not restore the notifications its soft delete removed. Use `cleanup_on_soft_delete => false` when restores are common in your application.
:::

The default is `true` on purpose: this package exists to remove notifications about records that are gone. The former name `delete_on_soft_delete` still works, and wins while your config sets it.

### Keep Them After a Permanent Delete

```php title="config/pharaonic/notification-dependencies.php"
'cleanup_on_soft_delete' => false,
'cleanup_on_force_delete' => false,
```

```php
$order->forceDelete();  // the notifications and their links stay
```

Permanent deletion also covers `delete()` on a model without `SoftDeletes`. The deletion is irreversible either way: with cleanup on, the notifications are gone for good.
