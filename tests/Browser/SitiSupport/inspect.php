<?php

// Standalone metadata inspection. Do not boot Laravel or read development settings.
use Tests\Browser\SitiSupport\TeamDatabase;

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['connection', 'schema'], true)) {
    exit(2);
}
require dirname(__DIR__, 3).'/vendor/autoload.php';

$stage = 'konfigurasi';
try {
    $values = TeamDatabase::settings();
    $stage = 'koneksi dan TLS';
    $pdo = new PDO(
        'mysql:host='.$values['DB_HOST'].';port=4000;dbname=terangdesa_uji_tim;charset=utf8mb4',
        $values['DB_USERNAME'], $values['DB_PASSWORD'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::MYSQL_ATTR_SSL_CA => $values['MYSQL_ATTR_SSL_CA'],
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
        ]
    );
    $identity = TeamDatabase::verify($pdo);
    echo json_encode($identity, JSON_THROW_ON_ERROR).PHP_EOL;
    if ($argv[1] === 'connection') {
        exit(0);
    }

    $stage = 'metadata skema';
    $tables = array_merge(TeamDatabase::CLEANUP_ORDER, [
        'wilayah', 'bukti_pengajuan', 'verification_results', 'staff_permissions', 'admin_activity_logs',
        'government_dashboard_views', 'inspection_assignments', 'notifikasi',
    ]);
    $queries = [
        'columns' => "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH,
            IS_NULLABLE, COLUMN_KEY, COLLATION_NAME, EXTRA,
            CASE WHEN COLUMN_DEFAULT IS NULL THEN NULL WHEN COLUMN_DEFAULT IN ('0', '1', 'CURRENT_TIMESTAMP', 'draft')
                 THEN COLUMN_DEFAULT ELSE '[masked]' END AS SAFE_DEFAULT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION",
        'indexes' => 'SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ORDER BY INDEX_NAME, SEQ_IN_INDEX',
        'references' => 'SELECT k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
            r.DELETE_RULE, r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
            AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ?',
    ];
    $missing = [];
    foreach ($tables as $table) {
        $metadata = [];
        foreach ($queries as $key => $sql) {
            $query = $pdo->prepare($sql);
            $query->execute([$table]);
            $metadata[$key] = $query->fetchAll(PDO::FETCH_ASSOC);
        }
        if (! $metadata['columns']) {
            $missing[] = $table;
        }
        echo json_encode([$table => $metadata], JSON_THROW_ON_ERROR).PHP_EOL;
    }
    if ($missing) {
        fwrite(STDERR, 'Tabel tidak terlihat: '.implode(', ', $missing).PHP_EOL);
        exit(1);
    }
} catch (Throwable) {
    fwrite(STDERR, 'Pemeriksaan berhenti pada tahap '.$stage.'.'.PHP_EOL);
    exit(1);
}
