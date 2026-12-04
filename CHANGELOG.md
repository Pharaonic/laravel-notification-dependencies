# Changelog

All notable changes to this project are documented here.

## 13.3.0 - 2026-12-04

### Added

- Supports PHP 8.6.
- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline and a `notification-dependencies-development` skill, installed into your coding agent by `php artisan boost:install`. Boost 2 installs both.
- `cleanup_on_soft_delete` (default `true`) and `cleanup_on_force_delete` (default `true`). The first is the new name of `delete_on_soft_delete`; the second lets a permanent delete (`forceDelete()`, or `delete()` without `SoftDeletes`) keep the notifications. Soft-delete cleanup stays on by default: the package exists to remove notifications about records that are gone.

### Fixed

- In tests that use `RefreshDatabase`, `DependentNotificationsDeleted` was never dispatched, because the test transaction counted as the outermost one and never commits. It no longer counts, so `Event::fake()` sees the event.

### Changed

- On MariaDB 11.6+ with `innodb_snapshot_isolation`, linking outside a transaction retries error 1020 up to five runs in all, with a short jittered pause, instead of once.
- The internal relation behind `dependentNotifications()` declares its return types.
- The documentation describes how `dependable_id` compares string keys (case-insensitive on the MySQL and MariaDB default collations).

### Compatibility

- Laravel 13.0+ on PHP 8.3 to 8.6. No breaking change: `delete_on_soft_delete` still works and wins while a published config sets it, and every default stays the same.

## 13.2.0 - 2026-12-04

### Added

- `DependentNotificationsDeleted`, dispatched once per deleted model whose notifications were deleted, after the outermost transaction commits, never for a rollback. The `events` option turns it off, and `Model::withoutDependentNotificationEvents()` suppresses it for one call.
- English and Arabic translations of every message, published with the `notification-dependencies-translations` tag.
- The `notification-dependencies-migrations` tag publishes the migration under the current date, so it runs after the application's `notifications` migration on a fresh database. Until a copy is published, the package runs its own.

### Fixed

- A fresh database (`migrate:fresh`, `RefreshDatabase`, CI) failed when the `notifications` migration was dated after the package migration. Publish the migration to fix it; the error message and the troubleshooting guide now say so.
- On MariaDB 11.6+ with `innodb_snapshot_isolation`, a dependency changed after the snapshot (error 1020) left the connection believing a transaction was open, and the error was hidden by a savepoint error. The connection is now reset and the error rethrown; outside a transaction, linking is retried once.

### Changed

- The migration does nothing when the table it creates already exists with its columns, so a published copy runs over a table created by the package migration.
- Every PHP file declares `strict_types`.
- CI runs the tests against MySQL, MariaDB and PostgreSQL inside the quality gate.

### Compatibility

- Laravel 13.0+ on PHP 8.3 to 8.5. No breaking change: exception classes and English messages under the `en` locale stay the same, apart from the extra publish step in the missing-table message.

## 13.1.0 - 2026-11-12

### Changed

- A notification whose dependency no longer exists when it is sent is not sent on any channel. Before, only its database row was deleted after it was stored, and mail, broadcast, and other channels were still sent. This covers a dependency deleted while a queued notification waited, a row deleted without a model event, and a soft-deleted dependency while `delete_on_soft_delete` is `true`.

### Behavior Changes from 13.0.x

- Every channel of such a notification is skipped through a `NotificationSending` listener that returns `false`. Notifications without `HasDependencies` are not checked.
- `dependencies()` is also read before each channel sends, so an invalid return value throws before any channel sends.
- Sending a notification with dependencies runs one more query per notifiable and channel.

## 13.0.0 - 2026-11-07

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.

## 12.0.0 - 2026-11-07

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 or 8.5.
- The same API and behavior as 11.0.0.

## 11.0.0 - 2026-11-07

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 or 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0.

## 10.0.0 - 2026-11-07

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 or 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

## 9.0.0 - 2026-11-07

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.33+ on PHP 8.0, 8.1 or 8.2. Laravel 9.33 is the first 9.x release that requires a Carbon release (2.62.1+) working on PHP 8.2; with older ones, every date method throws a `TypeError` on PHP 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - 2026-11-07

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 or 8.1.
- The same API and behavior as 7.0.0.

## 7.0.0 - 2026-11-07

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - 2026-11-07

### Added

- `HasDependencies` for notifications: `dependsOn(Model ...$models)` and an overridable `dependencies()`, merged without duplicates.
- `HasDependentNotifications` for dependable models: deleting the model deletes every database notification that depends on it, and `dependentNotifications()` returns them.
- The `NotificationDependency` model with `notification()` and `dependable()` relations and a `whereDependable()` scope.
- A `notification_dependencies` table linked to `notifications` with a cascading foreign key, unique per notification and dependency, with string ids so integer, UUID, and ULID keys share it.
- Queued, multi-recipient, and morph-mapped notifications; a dependency already deleted at delivery deletes the new notification.
- `pharaonic.notification-dependencies.table`, `all_models` (any model can be a dependency without the trait), and `delete_on_soft_delete` settings.

### Compatibility

- Laravel 6.20+ on PHP 8.0.
