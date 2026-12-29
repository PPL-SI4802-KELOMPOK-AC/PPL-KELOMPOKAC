<?php

$runtime = getenv('PBI17_RUNTIME');
if (getenv('APP_ENV') !== 'testing' || ! $runtime || ! str_starts_with(basename($runtime), 'pbi17-dusk-')) {
    throw new RuntimeException('Router ini hanya untuk pengujian PBI 17.');
}

$raceBarrier = static function () use ($runtime) {
    $connection = \Illuminate\Support\Facades\DB::connection();
    $connection->beforeExecuting(static function (string $sql) use ($runtime, $connection) {
        // Both controllers reach their real write after completing their reads.
        $action = match (true) {
            str_starts_with($sql, 'delete from `kategori_edukasi` ') => 'delete',
            str_starts_with($sql, 'update `artikel` set ') => 'assign',
            default => null,
        };
        if ($action === null) {
            return;
        }

        touch($runtime.'/'.$action.'.ready');
        $deadline = microtime(true) + 30;
        do {
            if (is_file($runtime.'/'.$action.'.release')) {
                \Tests\Browser\SitiSupport\TeamDatabase::verify($connection->getPdo());
                return;
            }

            usleep(20000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Operasi kategori belum dilepas oleh pengujian: '.$action);
    });
};

return require dirname(__DIR__).'/SitiSupport/router.php';
