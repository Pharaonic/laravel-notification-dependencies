<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\NotificationDependencies\Listeners\CancelNotificationsWithDeletedDependencies;
use Pharaonic\Laravel\NotificationDependencies\Listeners\RegisterNotificationDependencies;
use Pharaonic\Laravel\NotificationDependencies\Support\NotificationDependenciesManager;
use Pharaonic\Laravel\NotificationDependencies\Support\Transactions;

final class NotificationDependenciesServiceProvider extends ServiceProvider
{
    private const MIGRATION = '2026_11_06_000001_create_pharaonic_notification_dependencies_table.php';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notification-dependencies.php', 'pharaonic.notification-dependencies');

        $this->app->singleton(Transactions::class);
    }

    public function boot(Dispatcher $events): void
    {
        $events->listen(NotificationSending::class, CancelNotificationsWithDeletedDependencies::class);
        $events->listen(NotificationSent::class, RegisterNotificationDependencies::class);

        // Models with HasDependentNotifications clean up through their own
        // deleted event; this covers every other model when all_models is on.
        // The setting is read on each deletion, like dependsOn() reads it, so
        // a change made after boot applies to both.
        $events->listen('eloquent.deleted: *', function (string $event, array $payload) {
            $model = $payload[0] ?? null;

            if ($model instanceof Model
                && NotificationDependenciesManager::watchesAllModels()
                && ! NotificationDependenciesManager::usesTrait($model)) {
                NotificationDependenciesManager::purge($model);
            }
        });

        // Purge events wait for the outermost commit: Laravel's own
        // after-commit support starts at 8.19.
        $events->listen(TransactionBeginning::class, function (TransactionBeginning $event) {
            NotificationDependenciesManager::transactions()->began($event);
        });
        $events->listen(TransactionCommitted::class, function (TransactionCommitted $event) {
            NotificationDependenciesManager::transactions()->committed($event);
        });
        $events->listen(TransactionRolledBack::class, function (TransactionRolledBack $event) {
            NotificationDependenciesManager::transactions()->rolledBack($event);
        });

        // Loaded from the package until the application publishes it, so the
        // published copy, and never both, runs.
        $this->callAfterResolving('migrator', function (Migrator $migrator) {
            if ($this->publishedMigration() === null) {
                $migrator->path(__DIR__.'/../database/migrations');
            }
        });

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'notification-dependencies');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/notification-dependencies.php' => $this->app->configPath('pharaonic/notification-dependencies.php'),
            ], ['pharaonic', 'laravel-notification-dependencies', 'pharaonic-config', 'notification-dependencies-config']);

            // Published under the current time, so it runs after the
            // application's notifications migration, even on a fresh
            // database. Publishing again keeps the copy already published.
            $this->publishes([
                __DIR__.'/../database/migrations/'.self::MIGRATION => $this->publishedMigration()
                    ?? $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_pharaonic_notification_dependencies_table.php'),
            ], ['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/notification-dependencies'),
            ], ['pharaonic', 'laravel-notification-dependencies', 'pharaonic-translations', 'notification-dependencies-translations']);
        }
    }

    /**
     * The application's published copy of the migration, if any.
     */
    private function publishedMigration(): ?string
    {
        $files = glob($this->app->databasePath('migrations/*_create_pharaonic_notification_dependencies_table.php'));

        return is_array($files) && $files !== [] ? $files[0] : null;
    }
}
