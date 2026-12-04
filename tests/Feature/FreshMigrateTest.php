<?php

declare(strict_types=1);

/*
 * The migration order on a fresh database runs in tests/Isolated, one PHPUnit
 * process per test: the package migration and its published copy declare the
 * same class, so they cannot both load in this process.
 */
test('a fresh database migrates in the published order', function (string $method) {
    $root = dirname(__DIR__, 2);

    $process = proc_open(
        [
            PHP_BINARY, $root.'/vendor/phpunit/phpunit/phpunit', '--no-configuration', '--colors=never',
            '--filter', '/::'.$method.'$/', $root.'/tests/Isolated/FreshMigrate.php',
        ],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root
    );

    $this->assertIsResource($process);

    $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $this->assertSame(0, proc_close($process), (string) $output);
    $this->assertMatchesRegularExpression('/^(OK \(1 test|Tests: 1, )/m', (string) $output);
})->with([
    'without publishing' => 'test_without_publishing_the_package_migration_runs_first_and_explains_the_fix',
    'after publishing' => 'test_the_published_migration_runs_after_the_notifications_migration_on_a_fresh_database',
]);
