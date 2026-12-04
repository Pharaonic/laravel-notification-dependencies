<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Isolated;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Notifications\Console\NotificationTableCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * An application whose notifications migration is dated after the package
 * migration (issue #13), migrated the way a fresh database is: every
 * migration in one run. Each test runs in its own process, because the
 * package migration and its published copy declare the same class. Run by
 * PHPUnit from tests/Feature/FreshMigrateTest.php: Pest 1 cannot isolate
 * processes.
 *
 * @runTestsInSeparateProcesses
 *
 * @preserveGlobalState disabled
 */
final class FreshMigrate extends TestCase
{
    protected function freshDatabase(): void
    {
        $this->removeMigrations();
        $this->app->make(Kernel::class)->call('db:wipe', ['--force' => true]);
        $this->createNotificationsMigration();
    }

    protected function tearDown(): void
    {
        $this->removeMigrations();

        parent::tearDown();
    }

    public function test_without_publishing_the_package_migration_runs_first_and_explains_the_fix(): void
    {
        try {
            $this->app->make(Kernel::class)->call('migrate', ['--force' => true]);
            $this->fail('The package migration ran before the notifications table existed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('php artisan vendor:publish --tag=notification-dependencies-migrations', $e->getMessage());
        }
    }

    public function test_the_published_migration_runs_after_the_notifications_migration_on_a_fresh_database(): void
    {
        // Each Artisan command boots a new application: the published name is
        // taken after the notifications migration was created, and migrate
        // only sees the published copy.
        $this->refreshApplication();
        $this->app->make(Kernel::class)->call('vendor:publish', ['--tag' => 'notification-dependencies-migrations']);

        $this->refreshApplication();
        $kernel = $this->app->make(Kernel::class);
        $kernel->call('migrate', ['--force' => true]);

        $this->assertTrue(Schema::hasTable('notifications'));
        $this->assertTrue(Schema::hasTable($this->dependencyTable()));

        $ran = DB::table('migrations')->orderBy('id')->pluck('migration')->all();
        $this->assertCount(2, $ran);
        $this->assertStringEndsWith('_create_notifications_table', (string) $ran[0]);
        $this->assertStringEndsWith('_create_pharaonic_notification_dependencies_table', (string) $ran[1]);

        // And again on an empty database, as migrate:fresh, CI and RefreshDatabase do.
        $kernel->call('migrate:fresh', ['--force' => true]);

        $this->assertTrue(Schema::hasTable($this->dependencyTable()));
    }

    private function removeMigrations(): void
    {
        foreach (['*_create_notifications_table.php', '*_create_pharaonic_notification_dependencies_table.php'] as $pattern) {
            foreach (glob($this->app->databasePath('migrations/'.$pattern)) ?: [] as $file) {
                unlink($file);
            }
        }
    }

    /**
     * What "php artisan notifications:table" writes: Laravel's stub, named
     * with the current time.
     */
    private function createNotificationsMigration(): void
    {
        $stub = dirname((string) (new ReflectionClass(NotificationTableCommand::class))->getFileName()).'/stubs/notifications.stub';

        copy($stub, $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_notifications_table.php'));
    }
}
