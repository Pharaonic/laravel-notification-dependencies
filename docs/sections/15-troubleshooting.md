## Troubleshooting

### "A notification can only depend on a model that uses HasDependentNotifications"

The model you passed to `dependsOn()`, or returned from `dependencies()`, doesn't use the trait. Add `HasDependentNotifications` to the model, or set `all_models` to `true` when you can't edit it.

### "A notification cannot depend on an unsaved model"

The model hasn't been saved yet, so it has no key to link. Save it before you call `dependsOn()`:

```php
$comment = Comment::create($data);   // not new Comment($data)

$user->notify((new OrderCommented)->dependsOn($comment));
```

### The migration fails with "needs the [notifications] table first"

Laravel's `notifications` table didn't exist when the migration ran: it has no migration yet, or its migration is dated after this one. Create the `notifications` migration if you don't have one, publish this migration so it runs after it, and migrate:

```bash title="Terminal" no-line-numbers
php artisan notifications:table
php artisan vendor:publish --tag=notification-dependencies-migrations
php artisan migrate
```

If you published the migration before you created the `notifications` migration, delete the published `create_pharaonic_notification_dependencies_table` migration first, so it is published again under the current date.

### The migration fails with "table already exists"

Another table already uses the name `notification_dependencies`. Publish the configuration, set `table` to another name, and migrate again.

### "Record has changed since last read" (MariaDB error 1020)

On MariaDB 11.6+ with `innodb_snapshot_isolation`, a dependency was changed by another connection after your transaction read it, and the notification was sent inside that transaction. MariaDB rolled back your whole transaction, the notification included, so the connection's transaction level is reset to 0 and the `QueryException` is rethrown. Retry the whole transaction. Outside a transaction, the package retries once by itself.

### Notifications stay after a bulk delete

`Model::where(...)->delete()`, raw SQL, and database cascades fire no Eloquent events. Delete the models one by one:

```php
Order::where('status', 'cancelled')->get()->each->delete();
```

### Notifications stay after a soft delete

`cleanup_on_soft_delete` is `false` (or a published config still sets the former `delete_on_soft_delete` to `false`, which wins), so only a permanent delete removes them. Set it to `true` if a soft delete should count.

### Notifications stay after a force delete

`cleanup_on_force_delete` is `false`, so permanent deletes keep them. Set it to `true` to delete them.

### Notifications stay after adding a morph map

Links store the morph type at the moment the notification is sent. When you add or change a morph map alias later, older links still hold the previous type and no longer match the model. Update `dependable_type` in the dependency table to the new alias when you change the morph map.

### The notification is never sent

One of its dependencies no longer existed when the notification was sent, so no channel sent it. This happens with queued notifications whose dependency was deleted while the job waited, with dependencies deleted without a model event (a query builder delete, for example), and with dependencies that are already soft deleted while `cleanup_on_soft_delete` is `true`.

### The notification disappears right after it is sent

Its dependency was deleted between the check before sending and the database insert, so the new row was deleted when it was linked.

### "The notification was stored on the [...] connection"

The notifiable stores its notifications on a connection other than the default one of `DatabaseNotification`. The package only links and purges notifications on that default connection, so it deletes the notification and throws. Store notifications with dependencies on the default connection.

### Links remain on SQLite after deleting a notification yourself

SQLite enforces the cascading foreign key only when `foreign_key_constraints` is enabled on the connection. Enable it in `config/database.php`:

```php title="config/database.php"
'sqlite' => [
    // ...
    'foreign_key_constraints' => true,
],
```

The package already deletes the links explicitly whenever it deletes notifications itself.
