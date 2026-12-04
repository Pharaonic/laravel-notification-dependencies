<?php

declare(strict_types=1);

/*
 * A second process for the race tests: it deletes or updates one row inside
 * a transaction, says so on stdout, holds the transaction open for a while,
 * then commits. Configured through RACE_* environment variables.
 */

$env = static function (string $name): string {
    $value = getenv($name);

    return is_string($value) ? $value : '';
};

$pdo = new PDO($env('RACE_DSN'), $env('RACE_USERNAME'), $env('RACE_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$table = $env('RACE_TABLE');
$sql = $env('RACE_ACTION') === 'update'
    ? 'update '.$table.' set name = ? where id = ?'
    : 'delete from '.$table.' where id = ?';
$bindings = $env('RACE_ACTION') === 'update' ? ['changed', $env('RACE_ID')] : [$env('RACE_ID')];

$pdo->beginTransaction();
$pdo->prepare($sql)->execute($bindings);

fwrite(STDOUT, "changed\n");
fflush(STDOUT);

usleep((int) $env('RACE_HOLD_MS') * 1000);

$pdo->commit();

fwrite(STDOUT, "committed\n");
