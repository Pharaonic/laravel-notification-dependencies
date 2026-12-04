## Installation

The package links rows of Laravel's own `notifications` table, so that table has to exist before you migrate.

### Requirements

- PHP 8.0, 8.1 or 8.2
- Laravel 9.33 or newer on the 9.x line
- The `notifications` table of Laravel's database channel

### Create the Notifications Table

Skip this step when your application already stores database notifications.

```bash title="Terminal" no-line-numbers
php artisan notifications:table
php artisan migrate
```

### Composer Installation

```bash title="Terminal" no-line-numbers
composer require {package.composer}
```

The service provider is registered automatically through package discovery.

### Publish and Run the Migration

Publish the migration, then migrate to create the `notification_dependencies` table:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=notification-dependencies-migrations
php artisan migrate
```

The migration is published under the current date, so it runs after your `notifications` migration, including on a fresh database such as `migrate:fresh`, `RefreshDatabase` or CI. Publish it after the `notifications` migration is created. Publishing again keeps the copy you already have.

Until a copy is published in `database/migrations`, the package runs its own, dated `2026_11_06_000001`, so a plain `migrate` still works when your `notifications` migration is older than that. Once you publish it, the package stops running its own copy.

The migration stops with an explanation when the `notifications` table is missing, or when another table with the dependency table's name already exists.

:::tip Renaming the table
Set `table` in the published configuration **before** you run the migration. Changing it later does not rename an existing table.
:::

### Publish Configuration

Publish the configuration only when you need to rename the table, accept any model as a dependency, or change the soft-delete behavior:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=notification-dependencies-config
```

The file is published to `config/pharaonic/notification-dependencies.php`. See [Configuration](#configuration).

### Publish Translations (Optional)

Messages are translated into English and Arabic. Publish them to change their wording or add a language:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=notification-dependencies-translations
```

See [Translations](#translations).

:::success Installation Complete
You're all set. Add `HasDependentNotifications` to your models and `HasDependencies` to your notifications, as shown in [Basic Usage](#basic-usage).
:::
