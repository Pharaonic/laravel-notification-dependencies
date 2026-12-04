## Upgrade Guide

### From 12.1 to 12.2

12.2 is backward compatible: no code change is required.

- **Publish the migration** when your `notifications` migration is dated after `2026_11_06_000001`, or when a fresh database (`migrate:fresh`, `RefreshDatabase`, CI) failed with "needs the [notifications] table first":

  ```bash title="Terminal" no-line-numbers
  php artisan vendor:publish --tag=notification-dependencies-migrations
  ```

  The copy is dated now, so it runs after your `notifications` migration. On a database where the package migration already ran, the published copy runs once, sees the table it created, and leaves it in place.
- **Events.** Deleting a dependency now dispatches `DependentNotificationsDeleted` after the commit. Set `events` to `false` to turn them off. See [Events](#events).
- **Translations.** Messages are now translated, in English and Arabic. Code that compared exception messages still gets the same English text under the `en` locale. See [Translations](#translations).
- **MariaDB.** On MariaDB 11.6+ with `innodb_snapshot_isolation`, a dependency changed after your transaction read it now fails the send with the database's `QueryException` (error 1020), and the transaction is closed. See [Troubleshooting](#troubleshooting).

### From 12.0 to 12.1

No code change is required. See the changelog for the details.

### From 11.x to 12.x

Require `^12.0` with Laravel 12.0 or newer. The API and behavior are the same as on the matching 11.x release.
