## Events

When deleting a dependency deletes its notifications, the package dispatches `DependentNotificationsDeleted`, once per deleted model:

```php
use Pharaonic\Laravel\NotificationDependencies\Events\DependentNotificationsDeleted;

Event::listen(DependentNotificationsDeleted::class, function (DependentNotificationsDeleted $event) {
    $event->dependency;       // the deleted model
    $event->notificationIds;  // the ids of the deleted notifications
});
```

| Property | Type | Description |
| --- | --- | --- |
| `dependency` | `Model` | The model whose deletion deleted the notifications. |
| `notificationIds` | `array<int, string>` | The ids of every notification deleted with it, across batches. |

### When It Is Dispatched

- **After the commit.** Inside a transaction, the event waits until the outermost transaction on the notifications connection commits. Outside one, it is dispatched at once.
- **Never for a rollback.** When the deletion rolls back, at any level, the event is dropped; a later, unrelated commit doesn't dispatch it.
- **Only when something was deleted.** A model with no dependent notifications dispatches nothing, and so does a soft delete while `cleanup_on_soft_delete` is `false` (the `forceDelete()` that removes them later dispatches it), or a permanent delete while `cleanup_on_force_delete` is `false`.
- **In your tests.** The transaction `RefreshDatabase` wraps each test in is never committed, so it does not count: the event is dispatched as if your test's own outermost transaction were the outermost one, and `Event::fake([DependentNotificationsDeleted::class])` sees it.
- **For every dependable model**, with `HasDependentNotifications` or through `all_models`.

### Turning Them Off

Set `events` to `false` to dispatch none:

```php title="config/pharaonic/notification-dependencies.php"
'events' => false,
```

Or suppress them for one call, on any model, with `withoutDependentNotificationEvents()`. It returns the callback's result, scopes nest, and the events come back even when the callback throws:

```php
Order::withoutDependentNotificationEvents(function () use ($orders) {
    $orders->each->delete();
});
```

The decision is taken when the notifications are deleted, so a deletion made inside the scope stays silent when its transaction commits after the scope ended.

:::note
The name is not `withoutEvents()`, which Eloquent already uses to silence every model event.
:::
