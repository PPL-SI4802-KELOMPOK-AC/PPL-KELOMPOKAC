<?php

use Tests\Support\PBI19TestData;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    if ($argc === 1) {
        PBI19TestData::invalidateSelection();
    }
    if ($argc === 2 && str_starts_with($argv[1], '--find=')) {
        $keyword = substr($argv[1], strlen('--find='));
        echo json_encode(PBI19TestData::findRegions($keyword), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
        exit;
    }
    if ($argc !== 1) {
        throw new RuntimeException('Gunakan tanpa argumen untuk persiapan atau --find=nama untuk pencarian master.');
    }
    echo 'PBI19_REGION '.json_encode(PBI19TestData::prepare(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $exception) {
    // PDO failures can contain connection details, so only print controlled validation messages.
    $message = get_class($exception) === RuntimeException::class ? $exception->getMessage() : 'Pemeriksaan master wilayah gagal.';
    fwrite(STDERR, 'BLOCKED: '.$message.PHP_EOL);
    exit(1);
}
