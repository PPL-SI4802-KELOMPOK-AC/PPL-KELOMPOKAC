<?php

use Tests\Integration\TiDB\TiDbTestTarget;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $pdo = TiDbTestTarget::connect(TiDbTestTarget::configuration());
    $server = TiDbTestTarget::verify($pdo);
    TiDbTestTarget::verifySchema($pdo);
    echo 'READ-ONLY PASS: '.$server['db'].' '.$server['version'].PHP_EOL;
    echo 'Required columns and unique indexes verified. No fixtures written.'.PHP_EOL;
} catch (Throwable $exception) {
    // Never expose connection strings, SQL parameters or credentials.
    echo 'READ-ONLY BLOCKED: '.($exception instanceof RuntimeException && ! $exception instanceof PDOException
        ? $exception->getMessage() : 'Metadata verification failed.').PHP_EOL;
    exit(1);
}
