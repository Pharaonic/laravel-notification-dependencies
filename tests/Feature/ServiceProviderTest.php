<?php

declare(strict_types=1);

use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\NotificationDependencies\NotificationDependenciesServiceProvider;

test('the provider is registered', function () {
    $this->assertNotEmpty($this->app->getProviders(NotificationDependenciesServiceProvider::class));
});

test('the configuration is merged', function () {
    $this->assertSame([
        'table' => 'notification_dependencies',
        'events' => true,
        'all_models' => false,
        'cleanup_on_soft_delete' => true,
        'cleanup_on_force_delete' => true,
    ], config('pharaonic.notification-dependencies'));
});

test('the listeners are registered', function () {
    $events = $this->app['events'];

    $this->assertTrue($events->hasListeners(NotificationSent::class));
    $this->assertTrue($events->hasWildcardListeners('eloquent.deleted: App\\Anything'), 'It checks all_models on each deletion.');
});

test('the config publishes under its tags', function () {
    $target = publishPath($this->app->configPath('pharaonic/notification-dependencies.php'));

    foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-config', 'notification-dependencies-config'] as $tag) {
        $this->assertContains($target, publishTargets($tag), $tag);
    }
});

test('the migration publishes under its tags with the current timestamp', function () {
    foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations'] as $tag) {
        $targets = migrationTargets($tag);

        $this->assertCount(1, $targets, $tag);
        $this->assertSame(publishPath($this->app->databasePath('migrations')), dirname($targets[0]), $tag);
        $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_create_pharaonic_notification_dependencies_table\.php$/', basename($targets[0]), $tag);
        $this->assertGreaterThanOrEqual(date('Y_m_d'), substr(basename($targets[0]), 0, 10), $tag);
    }
});

test('the migration is loaded from the package until it is published', function () {
    $paths = array_map('realpath', $this->app->make('migrator')->paths());

    $this->assertContains(realpath(dirname(__DIR__, 2).'/database/migrations'), $paths);
});

test('a published copy replaces the package migration and is published again in place', function () {
    $published = $this->app->databasePath('migrations/2026_11_21_000000_create_pharaonic_notification_dependencies_table.php');
    file_put_contents($published, "<?php\n");

    try {
        $this->refreshApplication();

        $paths = array_map('realpath', $this->app->make('migrator')->paths());
        $this->assertNotContains(realpath(dirname(__DIR__, 2).'/database/migrations'), $paths);

        foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-migrations', 'notification-dependencies-migrations'] as $tag) {
            $targets = migrationTargets($tag);

            $this->assertCount(1, $targets, $tag);
            $this->assertSame(realpath($published), realpath($targets[0]), $tag);
        }
    } finally {
        unlink($published);
    }
});

test('the translations publish under their tags', function () {
    $target = publishPath($this->app->resourcePath('lang/vendor/notification-dependencies'));

    foreach (['pharaonic', 'laravel-notification-dependencies', 'pharaonic-translations', 'notification-dependencies-translations'] as $tag) {
        $this->assertContains($target, publishTargets($tag), $tag);
    }
});

/**
 * The publish targets of a tag, with one directory separator, so the
 * comparison holds on Windows too.
 *
 * @return array<int, string>
 */
function publishTargets(string $tag): array
{
    return array_values(array_map(
        'publishPath',
        ServiceProvider::pathsToPublish(NotificationDependenciesServiceProvider::class, $tag)
    ));
}

/**
 * @return array<int, string>
 */
function migrationTargets(string $tag): array
{
    return array_values(array_filter(publishTargets($tag), function (string $target): bool {
        return str_contains($target, 'create_pharaonic_notification_dependencies_table');
    }));
}

function publishPath(string $path): string
{
    return str_replace('\\', '/', $path);
}
