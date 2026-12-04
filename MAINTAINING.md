# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Deletes Laravel database notifications when any Eloquent model they depend on is deleted: `HasDependencies` on the notification, `HasDependentNotifications` on the model (optional with `all_models`), one `notification_dependencies` table linked to `notifications`, and its `NotificationDependency` model.

## Supported Laravel lines

One branch per Laravel major, from `6.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. `6.x` runs PHPUnit; later lines run Pest.

## Core library

None. Everything the package does is Laravel notification and Eloquent glue.

## Public API invariants

Configuration keys (`pharaonic.notification-dependencies.*`), publish tags, and registered Blade, Artisan, macro, and validation names are public API.

- Configuration: `pharaonic.notification-dependencies.table` (default `notification_dependencies`), `pharaonic.notification-dependencies.events` (default `true`, read when a purge runs), `pharaonic.notification-dependencies.all_models` (default `false`, read on every use), `pharaonic.notification-dependencies.cleanup_on_soft_delete` (default `true`), and `pharaonic.notification-dependencies.cleanup_on_force_delete` (default `true`). `delete_on_soft_delete` is the former name of `cleanup_on_soft_delete` and a compatibility alias: it is not in the package config, and when an application's config sets it (a config published before the rename), its value wins. All three are read on every use.
- Publish tags: `pharaonic`, `laravel-notification-dependencies`, `pharaonic-config`, `notification-dependencies-config`, `pharaonic-migrations`, `notification-dependencies-migrations`, `pharaonic-translations`, and `notification-dependencies-translations`.
- Translations: the `notification-dependencies::messages` keys, in `en` and `ar`, with the same `:placeholders`. Every exception message comes from them through `Support\MessageTranslator`, which falls back to the package's English file. They publish to `lang_path('vendor/notification-dependencies')` from 9.x on.
- `Events\DependentNotificationsDeleted` (`dependency`, `notificationIds`) and the static `HasDependentNotifications::withoutDependentNotificationEvents(callable)`, named so it does not clash with Eloquent's `Model::withoutEvents()`.
- `HasDependencies`: `dependsOn(Model ...$models): static` and `dependencies(): array`. Its `$notificationDependencies` property is internal.
- `HasDependentNotifications`: `dependentNotifications(): MorphToMany` of `Illuminate\Notifications\DatabaseNotification`.
- `dependsOn()` and `dependencies()` throw `InvalidArgumentException` for a model without `HasDependentNotifications` (unless `all_models`), an unsaved model, a key that is not an integer or non-empty string, or a value longer than its column.
- `Models\NotificationDependency` with `notification()`, `dependable()`, `scopeWhereDependable()`, the constant `DEFAULT_TABLE`, and the columns `notification_id`, `dependable_type`, `dependable_id`. The model only maps the table. The class is public and not final, so `getTable()` keeps no return type: adding one would break a subclass that overrides it untyped.
- Internal: `Support\NotificationDependenciesManager` (the entry point: identities, config, shared queries, `dependenciesExist()`, `link()` and `purge()`), `Actions\CheckDependencies`, `Actions\LinkDependencies` and `Actions\PurgeDependentNotifications` (one operation each, called through the manager), `Listeners\*`, `Relations\*`, and `Support\MessageTranslator`, `Support\EventSwitch` and `Support\Transactions`.

## Package-specific constraints

- Soft-delete cleanup defaults to `true` (owner-approved package-specific exception to the Pharaonic default `cleanup_on_soft_delete=false`, decided 2026-12-04): the package exists to remove notifications about models that are gone, and `true` is the released behavior of every line. `cleanup_on_force_delete` defaults to `true`; permanent deletion includes models without `SoftDeletes`. `cleanup_on_soft_delete` also decides whether a soft-deleted dependency counts as gone when sending and linking. `cleanup_on_force_delete` only decides whether stored notifications are deleted: a notification whose dependency no longer exists is never sent.
- The connection follows `DatabaseNotification` (recorded 2026-12-04) rather than a `connection` key: where a notification is stored is decided by Laravel (the notifiable's `notifications()` relation on `DatabaseNotification`), not by the package, and the links reference those rows by foreign key, so the dependency table has to live beside them. A `connection` key could only repeat that connection, or split the links from their notifications. Notifications stored elsewhere are rejected when linking.
- There is no `model` key (recorded 2026-12-04): every read and write goes through the query builder on the configured `table`, never through `NotificationDependency`, so a replacement model would change nothing the package does. `NotificationDependency` is offered for applications' own queries; they can extend it.
- `dependable_id` is one `varchar(191)` column for every key type instead of a `key_type` option (recorded 2026-12-04): one notification depends on models of different key types, so one table has to hold integer, UUID, ULID and string keys together. Integers are stored as decimal strings. Comparisons follow the column's collation, which the public docs describe (case-insensitive on the MySQL/MariaDB defaults, exact on PostgreSQL and SQLite).

- The migration file name `2026_11_06_000001_create_pharaonic_notification_dependencies_table.php` and its class `CreatePharaonicNotificationDependenciesTable` never change. The class is named because `6.x` supports Laravel below 8.37.
- Later schema changes go in new migrations, never in the released one. The migration refuses to run without the `notifications` table or over another table with its name; over the table it created itself (the columns `notification_id`, `dependable_type`, `dependable_id`), it does nothing.
- The provider loads the migration from the package until a `*_create_pharaonic_notification_dependencies_table.php` exists in `database/migrations`, so only one copy runs (the two declare the same class, and the migrator requires each file once). Publishing names the copy with the current time, so it runs after the application's `notifications` migration on a fresh database, and publishes over an existing copy in place.
- A link is identified by (`dependable_type`, `dependable_id`): unique with `notification_id`, indexed for the lookup on deletion. The connection is not stored (decided 2026-11-06, kept 2026-12-04): models of one class on several connections share links, and deleting one deletes the other's notifications. This is documented, not prevented. The path for a future major is a nullable connection column added in a new migration, matched when set, with the released migration left unchanged. The identity keeps the class and connection in memory only, to check each dependency exists on its own connection.
- Before each send, a synchronous `NotificationSending` listener reads the dependency rows (`Actions\CheckDependencies`, unlocked) and returns `false` when one is gone, so no channel sends it, queued or not. It returns `null` otherwise, because Laravel's `until()` stops at the first non-null listener response. It runs once per notifiable and channel and is never cached, so a dependency deleted between two channels stops the later ones.
- Registration happens in a synchronous `NotificationSent` listener, because `DatabaseChannel::send()` returns the stored row only there. Links are inserted, then the dependency rows are read again `FOR UPDATE` (selected, not counted: PostgreSQL does not lock aggregates). A concurrent delete either commits first and the check sees it, or waits for the links to commit and its purge sees them. The lock only orders dependencies on the notifications connection. When fewer rows than keys come back, each key is checked alone, so a case-insensitive collation matching two keys to one row is not a missing dependency. A dependency class that no longer exists counts as deleted, without an exception. On any other failure the new row is deleted and the exception rethrown; the listener does not swallow it, since how sending and queue retries react to an exception is Laravel's behavior.
- The package works on one connection: the default connection of `DatabaseNotification`, from `NotificationDependenciesManager::notificationModel()`. Linking rejects a notification stored elsewhere, purging and `dependentNotifications()` read there.
- Identity rules live in `NotificationDependenciesManager::resolve()` only: `identify()` throws its reason, `identityOf()` returns null, so linking and purging never disagree.
- Deletion uses each model's own `deleted` event through the trait. An `eloquent.deleted: *` wildcard is always registered and reads `all_models` on each deletion, like `dependsOn()`, so a change after boot applies to both; it skips models with the trait so nothing is purged twice. Trait checks are cached per class. Laravel 6 fires `deleted` for `forceDelete()` with `isForceDeleting()` true; there is no reliance on `forceDeleted`.
- A purge that deleted notifications dispatches `DependentNotificationsDeleted` once, with every id across batches, through `Support\Transactions`: after the outermost commit on the notifications connection, dropped when its level rolls back (the same mechanism on every line, rather than Laravel's own after-commit callbacks). Whether it dispatches (`events`, the scope) is decided when the purge runs. Transactions that began without a `TransactionBeginning` event do not count as outermost: `RefreshDatabase` opens the test transaction with the connection's event dispatcher unset on every supported line, so the lowest unannounced levels are treated as outside any transaction, and an application's tests see the event with `Event::fake()`.
- MariaDB 11.6+ with `innodb_snapshot_isolation` fails the locked read with error 1020 and rolls back the whole transaction. Linking manages its transaction by hand and rolls the connection back to level 0 on 1020, since Laravel's savepoint rollback would fail and hide the error. Outside a caller's transaction it retries, with one budget of 5 runs and a short, growing, jittered pause between them; inside one, the error goes to the caller. Linking never passes `attempts` to `transaction()`, so Laravel's own 1020 handling (12.29+) never applies to it. The error is classified from `errorInfo[1]` of the driver exception only, never from the message, which carries the bindings.
- Writes and deletes are set-based, at most 500 ids per statement, and never hydrate notifications.
- Ids are stored as strings (`varchar(191)`), so `DependentNotificationsMorphToMany` binds and compares the parent key as a string in lazy loads, eager loads, `has()`, `whereHas()`, and `withCount()`: PostgreSQL refuses `varchar = integer`. MySQL and MariaDB use `CONCAT()` rather than `CAST()`, which fails when the connection collation differs from the table's.
- `phpstan.neon.dist` also analyses `tests/Fixtures`: PHPStan analyses a trait only through a class that uses it.
- The `databases` job of `build.yml` runs the suite against MySQL 8.4, MariaDB 11 and PostgreSQL 16 through the `DEPENDENCIES_DB*` environment variables, inside the quality gate. `RaceTest` changes a dependency from a second process (`tests/Fixtures/Processes/hold-row-change.php`); `RecordChangedTest` runs a real 1020 on MariaDB with snapshot isolation.
- `tests/Isolated/FreshMigrate.php` runs the real migration order on a fresh database under PHPUnit, one process per test started by `tests/Feature/FreshMigrateTest.php`, because the package migration and its published copy declare the same class.
- Laravel Boost resources (from `10.x`): `resources/boost/guidelines/core.blade.php` and the `notification-dependencies-development` skill, written from the public API and kept in step with it. `resources/boost` is never export-ignored; `tests/Unit/BoostResourcesTest.php` checks the guideline names the skill and the skill's frontmatter.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

## Documentation

https://pharaonic.dev/packages/laravel/notification-dependencies

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.
