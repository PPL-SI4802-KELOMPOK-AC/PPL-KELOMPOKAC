<?php

use Tests\Integration\TiDB\TiDbFixtureProvisioner;
use Tests\Integration\TiDB\TiDbTestTarget;

require dirname(__DIR__, 3).'/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || getenv('TIDB_FIXTURE_WRITE') !== '1'
    || $argc !== 2 || ! preg_match('/\A--admin-id=([1-9][0-9]*)\z/', $argv[1], $matches)) {
    fwrite(STDERR, 'BLOCKED before connecting: explicit fixture approval and --admin-id are required.'.PHP_EOL);
    exit(1);
}

try {
    $pdo = TiDbTestTarget::connect(TiDbTestTarget::configuration());
    $result = (new TiDbFixtureProvisioner($pdo))->provision($matches[1]);
    echo 'TIDB_PROVISIONED '.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    // Never print a PDO exception or its trace: SQL parameters can contain password hashes.
    fwrite(STDERR, 'BLOCKED: provisioning did not complete successfully. Verify fixture state read-only before any retry.'.PHP_EOL);
    exit(1);
}
