<?php

namespace Tests\Browser\SitiSupport;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use Dotenv\Dotenv;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;
use Throwable;

final class TeamDatabase
{
    public const CLEANUP_ORDER = [
        'riwayat_status_pengajuan', 'lokasi_pengajuan', 'pengajuan_plts',
        'staff_profile_assignments', 'staff_profile_permissions', 'staff_access_profiles',
        'artikel', 'kategori_edukasi', 'users',
    ];

    private const TARGET = 'terangdesa_uji_tim';

    // Only the runner reads this dedicated file. Never inherit development credentials.
    public static function settings(): array
    {
        $file = realpath((string) getenv('SITI_TIDB_ENV'));
        if (getenv('DB_DUSK_DATABASE') !== self::TARGET
            || ! $file || ! is_file($file) || ! is_readable($file)
            || str_starts_with($file, dirname(__DIR__, 3).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Konfigurasi eksternal atau izin fixture TiDB belum tersedia.');
        }

        try {
            $values = Dotenv::parse(file_get_contents($file));
        } catch (Throwable) {
            throw new RuntimeException('Konfigurasi TiDB khusus pengujian tidak dapat dibaca.');
        }

        foreach (['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'MYSQL_ATTR_SSL_CA'] as $key) {
            if (! is_string($values[$key] ?? null) || trim($values[$key]) === '') {
                throw new RuntimeException('Konfigurasi koneksi testing tidak lengkap.');
            }
        }
        $ca = realpath($values['MYSQL_ATTR_SSL_CA']);
        if (($values['DB_DATABASE'] ?? null) !== self::TARGET || ($values['DB_CONNECTION'] ?? null) !== 'mysql'
            || ($values['DB_DUSK_DATABASE'] ?? self::TARGET) !== self::TARGET
            || ! preg_match('/\A[a-z0-9.-]+\.tidbcloud\.com\z/i', $values['DB_HOST'])
            || $values['DB_PORT'] !== '4000' || ! $ca || ! is_file($ca) || ! is_readable($ca)
            || ! empty($values['DB_URL']) || ! empty($values['DATABASE_URL']) || ! empty($values['DB_SOCKET'])) {
            throw new RuntimeException('Target atau CA TiDB ditolak sebelum koneksi.');
        }

        $values['MYSQL_ATTR_SSL_CA'] = $ca;

        return $values;
    }

    public static function environment(string $directory, int $port): array
    {
        if (getenv('SITI_TIDB_WRITE_APPROVED') !== '1') {
            throw new RuntimeException('Izin penulisan fixture belum tersedia.');
        }
        $values = self::settings();
        $ca = $values['MYSQL_ATTR_SSL_CA'];
        $id = bin2hex(random_bytes(8));

        return [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => "$directory/$id-config.php", 'APP_ROUTES_CACHE' => "$directory/$id-routes.php",
            'LARAVEL_STORAGE_PATH' => $directory, 'VIEW_COMPILED_PATH' => $directory, 'LOG_CHANNEL' => 'null',
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => self::TARGET, 'DB_DUSK_DATABASE' => self::TARGET,
            'DB_HOST' => $values['DB_HOST'], 'DB_PORT' => $values['DB_PORT'],
            'DB_USERNAME' => $values['DB_USERNAME'], 'DB_PASSWORD' => $values['DB_PASSWORD'],
            'DB_URL' => '', 'DATABASE_URL' => '', 'DB_SOCKET' => '', 'MYSQL_ATTR_SSL_CA' => $ca,
            'DB_CHARSET' => 'utf8mb4', 'DB_COLLATION' => 'utf8mb4_bin',
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'cookie', 'SESSION_DOMAIN' => 'null', 'SESSION_SECURE_COOKIE' => 'false',
            'SITI_FIXTURE_JOURNAL' => '', 'SESSION_COOKIE' => 'siti_'.$id, 'SITI_TIDB_WRITE_APPROVED' => '1',
        ];
    }

    public static function protect(Application $app): void
    {
        if (getenv('APP_ENV') !== 'testing' || getenv('SITI_TIDB_WRITE_APPROVED') !== '1'
            || getenv('DB_DUSK_DATABASE') !== self::TARGET || getenv('DB_DATABASE') !== self::TARGET
            || $app->configurationIsCached()) {
            throw new RuntimeException('Environment TiDB tidak aman.');
        }

        $app->loadEnvironmentFrom('.siti-disabled-'.bin2hex(random_bytes(8)));
        $app->afterBootstrapping(LoadConfiguration::class, static function () use ($app) {
            $config = $app['config']->get('database.connections.mysql');
            if ($app['config']->get('database.default') !== 'mysql' || $config['driver'] !== 'mysql'
                || $config['database'] !== self::TARGET || $config['prefix'] !== ''
                || isset($config['read']) || isset($config['write']) || getenv('DB_URL') || getenv('DB_SOCKET')
                || ! empty($config['url']) || ! empty($config['unix_socket']) || getenv('DATABASE_URL')
                || $config['username'] !== getenv('DB_USERNAME') || $config['password'] !== getenv('DB_PASSWORD')
                || $config['host'] !== getenv('DB_HOST') || (string) $config['port'] !== '4000'
                || ! preg_match('/\A[a-z0-9.-]+\.tidbcloud\.com\z/i', $config['host'])
                || ! extension_loaded('pdo_mysql')
                || ($config['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null) !== true
                || empty($config['options'][PDO::MYSQL_ATTR_SSL_CA])
                || $config['options'][PDO::MYSQL_ATTR_SSL_CA] !== getenv('MYSQL_ATTR_SSL_CA')) {
                throw new RuntimeException('Koneksi Laravel tidak sesuai dengan target TiDB.');
            }

            unset($config['url']);
            $config['options'][PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
            $app['config']->set([
                'database.connections' => ['mysql' => $config],
                'cache.default' => 'array', 'cache.stores.file' => ['driver' => 'array'],
                'session.driver' => 'cookie', 'queue.default' => 'sync', 'queue.failed.driver' => null,
            ]);

            // Browser requests and the runner share the private per-test ID journal.
            if ($journal = getenv('SITI_FIXTURE_JOURNAL')) {
                $app['events']->listen('eloquent.created: '.Artikel::class, static function (Artikel $article) use ($journal) {
                    self::record($journal, 'artikel', $article->id, ['penulis_id' => $article->penulis_id]);
                });
                $app['events']->listen('eloquent.created: '.KategoriEdukasi::class, static function (KategoriEdukasi $category) use ($journal) {
                    self::record($journal, 'kategori_edukasi', $category->id, ['nama' => $category->nama]);
                });
            }

            $app['events']->listen(ConnectionEstablished::class, static function ($event) use ($app, $config) {
                $db = $event->connection;
                $pdo = null;
                $db->setReconnector(static fn () => throw new RuntimeException('Koneksi putus.'));
                $assertConnection = static function () use ($db, &$pdo) {
                    if (! $pdo || $db->getRawPdo() !== $pdo || ($db->getRawReadPdo() ?? $pdo) !== $pdo) {
                        throw new RuntimeException('Koneksi berubah selama pengujian.');
                    }
                };
                $db->beforeStartingTransaction(static function () use ($assertConnection, &$pdo) {
                    $assertConnection();
                    self::verify($pdo);
                });
                $db->beforeExecuting(static function (string $sql, array $bindings) use ($assertConnection, &$pdo, $app) {
                    $assertConnection();
                    if (stripos($sql, 'dusk_admin_') !== false || str_contains($sql, ';')) {
                        throw new RuntimeException('Koneksi atau query tidak diizinkan.');
                    }
                    // Laravel wraps both SELECTs in the admin dashboard's UNION ALL.
                    if (preg_match('/^select\b/i', $sql)
                        || preg_match('/^\(select\b.+\) union all \(select\b.+\)$/iD', $sql)) {
                        return;
                    }
                    $journal = $app->bound('siti.journal') ? $app->make('siti.journal') : getenv('SITI_FIXTURE_JOURNAL');
                    if (! $journal || ! preg_match('/^siti-([a-f0-9]{16})\.jsonl$/D', basename($journal), $run)) {
                        throw new RuntimeException('Jurnal fixture aktif tidak tersedia.');
                    }
                    FixtureWrites::check($sql, $bindings, $run[1], self::records($journal), PHP_SAPI === 'cli-server');
                    self::verify($pdo);
                });
                if ($db->getNameWithReadWriteType() !== 'mysql' || $db->getConfig('read') || $db->getConfig('write')
                    || $db->getConfig('url') || $db->getRawReadPdo() !== null
                    || array_intersect_key($db->getConfig(), $config) !== $config) {
                    throw new RuntimeException('Koneksi tambahan tidak diizinkan.');
                }
                try {
                    $candidate = $db->getPdo();
                    self::verify($candidate);
                    if ($candidate !== $db->getReadPdo()) {
                        throw new RuntimeException();
                    }
                    $pdo = $candidate;
                } catch (Throwable) {
                    throw new RuntimeException('Identitas atau TLS koneksi TiDB tidak dapat diverifikasi.');
                }
            });
        });
        $app->booting(static fn () => $app['db']->connection());
    }

    public static function records(string $file): array
    {
        $handle = $file !== '' ? @fopen($file, 'rb') : false;
        if (! $handle || ! flock($handle, LOCK_SH)) {
            throw new RuntimeException('Jurnal fixture tidak tersedia.');
        }
        try {
            $records = [];
            while (($line = fgets($handle)) !== false) {
                [$table, $id, $owner] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if (! in_array($table, self::CLEANUP_ORDER, true) || ! is_int($id) || $id < 1
                    || ! is_array($owner) || ! $owner || isset($records[$table][$id])) {
                    throw new RuntimeException('Catatan kepemilikan fixture tidak valid.');
                }
                $records[$table][$id] = $owner;
            }
            if (! feof($handle)) {
                throw new RuntimeException('Pembacaan jurnal belum selesai.');
            }

            return $records;
        } finally {
            fclose($handle);
        }
    }

    public static function record(string $file, string $table, int $id, array $owner): void
    {
        $line = json_encode([$table, $id, $owner], JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException('ID fixture tidak dapat dicatat.');
        }
    }

    public static function verify(PDO $pdo): array
    {
        [$name, $version] = $pdo->query('SELECT DATABASE(), VERSION()')->fetch(PDO::FETCH_NUM);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $name !== self::TARGET || stripos($version, 'TiDB') === false) {
            throw new RuntimeException('Database aktif bukan TiDB uji tim.');
        }
        $cipher = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetchColumn(1);
        if (! $cipher) {
            throw new RuntimeException('TLS tidak aktif.');
        }

        return compact('name', 'version', 'cipher');
    }
}
