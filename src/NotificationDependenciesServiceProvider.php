<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\NotificationDependencies\Listeners\CancelNotificationsWithDeletedDependencies;
use Pharaonic\Laravel\NotificationDependencies\Listeners\RegisterNotificationDependencies;
use Pharaonic\Laravel\NotificationDependencies\Support\NotificationDependenciesManager;

final class NotificationDependenciesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notification-dependencies.php', 'pharaonic.notification-dependencies');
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

        // Loaded from the package until the application publishes it, so the
        // published copy, and not both, runs.
        $this->callAfterResolving('migrator', function (Migrator $migrator) {
            if ($this->publishedMigration() === null) {
                $migrator->path(__DIR__.'/../database/migrations');
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/notification-dependencies.php' => $this->app->configPath('pharaonic/notification-dependencies.php'),
            ], ['pharaonic', 'laravel-notification-dependencies', 'pharaonic-config', 'notification-dependencies-config']);

            // Published under the current time, so it runs after the
            // application's notifications migration, even on a fresh
            // database. Publishing again keeps the copy already published.
            $this->publishes([
                __DIR__.'/../database/migrations/2026_11_06_000001_create_pharaonic_notification_dependencies_table.php' => $this->publishedMigration()
                    ?? $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_pharaonic_notification_dependencies_table.php'),
            ], ['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations']);
        }
    }

    /**
     * The application's published copy of the migration, if any.
     */
    private function publishedMigration(): ?string
    {
        $files = glob($this->app->databasePath('migrations/*_create_pharaonic_notification_dependencies_table.php'));

        return $files ? $files[0] : null;
    }
}
