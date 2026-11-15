<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\NotificationDependencies\NotificationDependenciesServiceProvider;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_the_provider_is_registered(): void
    {
        $this->assertNotEmpty($this->app->getProviders(NotificationDependenciesServiceProvider::class));
    }

    public function test_the_configuration_is_merged(): void
    {
        $this->assertSame([
            'table' => 'notification_dependencies',
            'all_models' => false,
            'delete_on_soft_delete' => true,
        ], config('pharaonic.notification-dependencies'));
    }

    public function test_the_listeners_are_registered(): void
    {
        $events = $this->app['events'];

        $this->assertTrue($events->hasListeners(NotificationSent::class));
        $this->assertTrue($events->hasWildcardListeners('eloquent.deleted: App\\Anything'), 'It checks all_models on each deletion.');
    }

    public function test_the_config_publishes_under_its_tags(): void
    {
        $target = $this->app->configPath('pharaonic/notification-dependencies.php');

        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-config', 'notification-dependencies-config'] as $tag) {
            $paths = ServiceProvider::pathsToPublish(NotificationDependenciesServiceProvider::class, $tag);

            $this->assertContains($target, $paths, $tag);
        }
    }

    public function test_the_migration_publishes_under_its_tags_with_the_current_timestamp(): void
    {
        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations'] as $tag) {
            $targets = array_values(array_filter(
                ServiceProvider::pathsToPublish(NotificationDependenciesServiceProvider::class, $tag),
                fn (string $target) => str_contains($target, 'create_pharaonic_notification_dependencies_table'),
            ));

            $this->assertCount(1, $targets, $tag);
            $this->assertSame($this->app->databasePath('migrations'), dirname($targets[0]), $tag);
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_create_pharaonic_notification_dependencies_table\.php$/', basename($targets[0]), $tag);
            $this->assertGreaterThanOrEqual(date('Y_m_d'), substr(basename($targets[0]), 0, 10), $tag);
        }
    }

    public function test_the_migration_is_not_loaded_automatically(): void
    {
        $this->app->forgetInstance('migrator');

        $paths = array_map('realpath', $this->app->make('migrator')->paths());

        $this->assertNotContains(realpath(dirname(__DIR__, 2).'/database/migrations'), $paths);
    }
}
