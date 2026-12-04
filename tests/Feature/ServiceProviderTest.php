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
            'events' => true,
            'all_models' => false,
            'cleanup_on_soft_delete' => true,
            'cleanup_on_force_delete' => true,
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
        $target = $this->path($this->app->configPath('pharaonic/notification-dependencies.php'));

        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-config', 'notification-dependencies-config'] as $tag) {
            $this->assertContains($target, $this->targets($tag), $tag);
        }
    }

    public function test_the_migration_publishes_under_its_tags_with_the_current_timestamp(): void
    {
        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations'] as $tag) {
            $targets = $this->migrationTargets($tag);

            $this->assertCount(1, $targets, $tag);
            $this->assertSame($this->path($this->app->databasePath('migrations')), dirname($targets[0]), $tag);
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_create_pharaonic_notification_dependencies_table\.php$/', basename($targets[0]), $tag);
            $this->assertGreaterThanOrEqual(date('Y_m_d'), substr(basename($targets[0]), 0, 10), $tag);
        }
    }

    public function test_the_migration_is_loaded_from_the_package_until_it_is_published(): void
    {
        $paths = array_map('realpath', $this->app->make('migrator')->paths());

        $this->assertContains(realpath(dirname(__DIR__, 2).'/database/migrations'), $paths);
    }

    public function test_a_published_copy_replaces_the_package_migration_and_is_published_again_in_place(): void
    {
        $published = $this->app->databasePath('migrations/2026_11_21_000000_create_pharaonic_notification_dependencies_table.php');
        file_put_contents($published, "<?php\n");

        try {
            $this->refreshApplication();

            $paths = array_map('realpath', $this->app->make('migrator')->paths());
            $this->assertNotContains(realpath(dirname(__DIR__, 2).'/database/migrations'), $paths);

            foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations'] as $tag) {
                $targets = $this->migrationTargets($tag);

                $this->assertCount(1, $targets, $tag);
                $this->assertSame(realpath($published), realpath($targets[0]), $tag);
            }
        } finally {
            unlink($published);
        }
    }

    public function test_the_translations_publish_under_their_tags(): void
    {
        $target = $this->path($this->app->resourcePath('lang/vendor/notification-dependencies'));

        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-translations', 'notification-dependencies-translations'] as $tag) {
            $this->assertContains($target, $this->targets($tag), $tag);
        }
    }

    /**
     * The publish targets of a tag, with one directory separator, so the
     * comparison holds on Windows too.
     *
     * @return array<int, string>
     */
    private function targets(string $tag): array
    {
        return array_values(array_map(
            [$this, 'path'],
            ServiceProvider::pathsToPublish(NotificationDependenciesServiceProvider::class, $tag)
        ));
    }

    /**
     * @return array<int, string>
     */
    private function migrationTargets(string $tag): array
    {
        return array_values(array_filter($this->targets($tag), function (string $target): bool {
            return str_contains($target, 'create_pharaonic_notification_dependencies_table');
        }));
    }

    private function path(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
