<?php

namespace Tests\Integration\TiDB;

use Dotenv\Dotenv;
use PDO;
use RuntimeException;
use Throwable;

final class TiDbTestTarget
{
    public const DATABASE = 'terangdesa_uji_tim';

    public const CONNECTION = 'tidb_integration';

    public static function guiEnabled(): bool
    {
        return getenv('GUI_TIDB_ENABLED') === '1'
            || getenv('PBI19_GUI_TIDB') === '1'
            || getenv('PBI20_GUI_TIDB') === '1';
    }

    public static function guiActorId(): string|false
    {
        foreach (['TIDB_GUI_ACTOR_ID', 'TIDB_PBI19_ACTOR_ID', 'TIDB_PBI20_ACTOR_ID'] as $key) {
            $value = getenv($key);
            if ($value !== false && $value !== '') {
                return $value;
            }
        }

        return false;
    }

    public static function configuration(): array
    {
        $root = dirname(__DIR__, 3);
        try {
            $values = Dotenv::parse(file_get_contents($root.'/.env.testing'));
        } catch (Throwable) {
            throw new RuntimeException('Cannot read the dedicated testing environment.');
        }

        $externalDatabase = getenv('DB_DATABASE');
        if (($values['DB_DATABASE'] ?? null) !== self::DATABASE
            || ($externalDatabase !== false && $externalDatabase !== '' && $externalDatabase !== self::DATABASE)
            || ($values['DB_CONNECTION'] ?? null) !== 'mysql'
            || ! preg_match('/\A[a-z0-9.-]+\.tidbcloud\.com\z/i', $values['DB_HOST'] ?? '')
            || ($values['DB_PORT'] ?? null) !== '4000'
            || ! empty($values['DB_URL']) || ! empty($values['DB_SOCKET'])) {
            throw new RuntimeException('Integration target rejected before connecting.');
        }

        $configuredCa = trim((string) ($values['MYSQL_ATTR_SSL_CA'] ?? ''), " \t\n\r\0\x0B\"'");
        $configuredCa = str_replace('\\/', '/', $configuredCa);
        $ca = realpath($configuredCa);
        if (($ca === false || ! is_file($ca))
            && basename(str_replace('\\', '/', $configuredCa)) === 'isrg-root-x1.pem') {
            $ca = realpath($root.'/resources/certs/isrg-root-x1.pem');
        }
        if ($ca === false || ! is_file($ca)) {
            throw new RuntimeException('Trusted CA certificate is unavailable.');
        }
        $certificateContents = @file_get_contents($ca);
        if ($certificateContents === false) {
            throw new RuntimeException('Trusted CA certificate is unavailable.');
        }
        $certificate = openssl_x509_parse($certificateContents);
        if (! $certificate || $certificate['validFrom_time_t'] > time() || $certificate['validTo_time_t'] <= time()) {
            throw new RuntimeException('Trusted CA certificate is outside its validity period.');
        }
        if (empty($values['DB_USERNAME']) || empty($values['DB_PASSWORD'])) {
            throw new RuntimeException('Testing database credentials are missing.');
        }

        return [
            'driver' => 'mysql', 'host' => $values['DB_HOST'], 'port' => 4000,
            'database' => self::DATABASE, 'username' => $values['DB_USERNAME'], 'password' => $values['DB_PASSWORD'],
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin', 'prefix' => '', 'strict' => true,
            'options' => [
                PDO::MYSQL_ATTR_SSL_CA => $ca,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
                PDO::ATTR_TIMEOUT => 10,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        ];
    }

    /**
     * Build the PBI-20 Dusk connection from its explicit test-only database
     * selector. The application's DB_DATABASE may remain pointed at the
     * normal database; it is temporarily hidden from the shared target guard
     * while .env.testing credentials and the fixed test schema are resolved.
     */
    public static function duskConfiguration(): array
    {
        if (getenv('DB_DUSK_DATABASE') !== self::DATABASE) {
            throw new RuntimeException('TiDB GUI Dusk requires DB_DUSK_DATABASE=terangdesa_uji_tim.');
        }

        $database = getenv('DB_DATABASE');
        $hadDatabase = $database !== false;
        if ($hadDatabase) {
            putenv('DB_DATABASE');
        }

        try {
            return self::configuration();
        } finally {
            if ($hadDatabase) {
                putenv('DB_DATABASE='.$database);
            }
        }
    }

    public static function verify(PDO $pdo): array
    {
        $server = $pdo->query('SELECT DATABASE() AS db, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
        if (($server['db'] ?? null) !== self::DATABASE || stripos($server['version'] ?? '', 'TiDB') === false) {
            throw new RuntimeException('Connected database is not the approved TiDB testing schema.');
        }

        return $server;
    }

    public static function verifyGovernmentActor(PDO $pdo, string $id, string $permission = 'dashboard.view'): array
    {
        if (! ctype_digit($id)) {
            throw new RuntimeException('The TiDB GUI actor ID must be numeric.');
        }

        $actor = $pdo->prepare('SELECT id, name, email, role, is_active FROM users WHERE id = ? AND role = ? AND is_active = 1 AND email LIKE ?');
        $actor->execute([$id, 'pemerintah', '%@example.test']);
        $row = $actor->fetch(PDO::FETCH_ASSOC);
        if (! is_array($row)) {
            throw new RuntimeException('The configured TiDB GUI actor is not an active Government test account.');
        }

        $access = $pdo->prepare(
            'SELECT COUNT(*) FROM staff_profile_assignments a '
            .'INNER JOIN staff_access_profiles p ON p.id = a.profile_id AND p.is_active = 1 '
            .'INNER JOIN staff_profile_permissions pp ON pp.profile_id = p.id '
            .'WHERE a.user_id = ? AND pp.permission_code = ?',
        );
        $access->execute([$id, $permission]);
        if ((int) $access->fetchColumn() < 1) {
            throw new RuntimeException('The configured TiDB GUI actor lacks '.$permission.'.');
        }

        return $row;
    }

    public static function connect(array $configuration): PDO
    {
        if (($configuration['database'] ?? null) !== self::DATABASE
            || ($configuration['driver'] ?? null) !== 'mysql'
            || ($configuration['port'] ?? null) !== 4000
            || ! preg_match('/\A[a-z0-9.-]+\.tidbcloud\.com\z/i', $configuration['host'] ?? '')
            || ($configuration['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null) !== true) {
            throw new RuntimeException('Integration connection rejected.');
        }
        try {
            $pdo = new PDO(
                'mysql:host='.$configuration['host'].';port='.$configuration['port'].';dbname='.self::DATABASE.';charset=utf8mb4',
                $configuration['username'], $configuration['password'],
                $configuration['options'] + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            self::verify($pdo);

            return $pdo;
        } catch (Throwable) {
            throw new RuntimeException('Could not verify the dedicated TiDB connection over TLS.');
        }
    }

    public static function verifySchema(PDO $pdo): void
    {
        $required = [
            'users' => ['id', 'name', 'email', 'role', 'is_active'],
            'government_dashboard_views' => ['id', 'user_id', 'name', 'normalized_name', 'year', 'kabupaten', 'kecamatan', 'desa', 'kondisi', 'created_at', 'updated_at'],
            'staff_profile_assignments' => ['user_id', 'profile_id'],
            'staff_access_profiles' => ['id', 'is_active'],
            'staff_profile_permissions' => ['profile_id', 'permission_code'],
            'wilayah' => ['id', 'kode_referensi', 'nama_wilayah', 'tingkat_wilayah', 'alamat_deskriptif', 'latitude', 'longitude', 'kondisi_listrik', 'jumlah_kk_terdampak', 'jumlah_warga_terdampak', 'sumber_data', 'data_per_tanggal', 'created_by'],
            'pengajuan_plts' => ['id', 'wilayah_id', 'status_terkini'],
            'kandidat_prioritas' => ['id', 'wilayah_id', 'posisi', 'catatan_pertimbangan', 'nama_wilayah_snapshot', 'kode_referensi_snapshot', 'created_at', 'updated_at'],
            'riwayat_kandidat_prioritas' => ['id', 'kandidat_id', 'user_id', 'jenis_aktivitas', 'waktu_aktivitas', 'data_sebelum', 'data_sesudah'],
        ];
        $query = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        foreach ($required as $table => $columns) {
            $query->execute([$table]);
            if (array_diff($columns, $query->fetchAll(PDO::FETCH_COLUMN))) {
                throw new RuntimeException('Required testing schema is incomplete: '.$table);
            }
        }
        $query = $pdo->prepare('SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 ORDER BY INDEX_NAME, SEQ_IN_INDEX');
        foreach (['government_dashboard_views' => [['user_id', 'normalized_name']], 'kandidat_prioritas' => [['wilayah_id'], ['posisi']]] as $table => $expected) {
            $query->execute([$table]);
            $indexes = [];
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $indexes[$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
            foreach ($expected as $index) {
                if (! in_array($index, $indexes, true)) {
                    throw new RuntimeException('Required unique index is missing: '.$table);
                }
            }
        }
    }
}
