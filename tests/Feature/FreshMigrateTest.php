<?php

declare(strict_types=1);

/*
 * The migration order on a fresh database runs in tests/Isolated, under
 * PHPUnit with each test in its own process: the package migration and its
 * published copy declare the same class.
 */
test('a fresh database migrates the published copy after the notifications migration', function () {
    $root = dirname(__DIR__, 2);

    $process = proc_open(
        [PHP_BINARY, $root.'/vendor/phpunit/phpunit/phpunit', '--no-configuration', '--colors=never', $root.'/tests/Isolated/FreshMigrate.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root
    );

    $this->assertIsResource($process);

    $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $this->assertSame(0, proc_close($process), (string) $output);
    $this->assertStringContainsString('OK (2 tests', (string) $output);
});
