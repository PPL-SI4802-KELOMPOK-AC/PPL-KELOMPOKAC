<?php

namespace Tests\Integration\TiDB;

use Dotenv\Dotenv;
use PDO;
use RuntimeException;
use Throwable;

/** Dedicated SELECT-only reader. Never exposes a production PDO to the test application. */
final class PBI19MasterSource
{
    public const DATABASE = 'terangdesa';

    public static function rows(?string $code = null): array
    {
        try {
            $values = Dotenv::parse(file_get_contents(dirname(__DIR__, 3).'/.env'));
            $tls = TiDbTestTarget::configuration()['options'];
            if (($values['DB_DATABASE'] ?? null) !== self::DATABASE
                || ($values['DB_CONNECTION'] ?? null) !== 'mysql'
                || ($values['DB_PORT'] ?? null) !== '4000'
                || ! preg_match('/\A[a-z0-9.-]+\.tidbcloud\.com\z/i', $values['DB_HOST'] ?? '')
                || ! empty($values['DB_URL']) || ! empty($values['DB_SOCKET'])) {
                throw new RuntimeException('Sumber master utama tidak sesuai konfigurasi TiDB.');
            }

            $pdo = new PDO(
                'mysql:host='.$values['DB_HOST'].';port=4000;dbname='.self::DATABASE.';charset=utf8mb4',
                $values['DB_USERNAME'], $values['DB_PASSWORD'],
                $tls + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $server = $pdo->query('SELECT DATABASE() AS db, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
            if (($server['db'] ?? null) !== self::DATABASE || stripos($server['version'] ?? '', 'TiDB') === false) {
                throw new RuntimeException('Sumber master utama tidak terverifikasi.');
            }

            // Fixed query and bound values only. No arbitrary SQL or Laravel connection registration.
            $sql = 'SELECT id,kode_referensi,nama_wilayah,latitude,longitude,jumlah_kk_terdampak,kondisi_listrik,sumber_data,data_per_tanggal FROM terangdesa.wilayah';
            $statement = $pdo->prepare($sql.($code === null ? ' WHERE kode_referensi LIKE ?' : ' WHERE kode_referensi = ?'));
            $statement->execute([$code ?? '32.%']);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            // Avoid leaking connection settings or credentials from driver exceptions.
            throw new RuntimeException('Pembacaan master terangdesa melalui koneksi SELECT-only gagal.');
        }
    }
}
