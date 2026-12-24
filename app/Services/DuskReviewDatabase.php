<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;

final class DuskReviewDatabase
{
    public const NAME = 'terangdesa_uji_tim';

    public static function connect(): Connection
    {
        if (! app()->environment('local') || app()->configurationIsCached()) {
            throw new LogicException('Khusus APP_ENV=local tanpa cache konfigurasi. Jalankan php artisan config:clear.');
        }

        if (env('DB_DUSK_DATABASE') !== self::NAME) {
            throw new LogicException('Atur DB_DUSK_DATABASE=terangdesa_uji_tim di .env.');
        }

        $config = config('database.connections.mysql');
        $config['database'] = self::NAME;
        $config['url'] = null;
        config(['database.connections.dusk_review' => $config]);
        DB::purge('dusk_review');

        $db = DB::connection('dusk_review');
        $server = $db->selectOne('SELECT DATABASE() AS nama, VERSION() AS versi');
        if ($server->nama !== self::NAME || ! str_contains($server->versi, 'TiDB')) {
            throw new LogicException('Akses ditolak: koneksi bukan schema uji tim di TiDB.');
        }

        return $db;
    }

    public static function runFromTicket(string $ticket): ?string
    {
        return preg_match('/^PLTS-DUSK-(TC(?:15|18)(?:0[1-9]|1[0-2])-[A-Z0-9]{10})-[1-9][0-9]*$/D', $ticket, $match)
            ? $match[1] : null;
    }

    public static function runFromEmail(string $email): ?string
    {
        return preg_match('/^dusk-((?:tc15(?:0[1-9]|1[0-2])|tc18(?:0[1-9]|1[0-3]))-[a-z0-9]{10})-[a-z0-9]{8}@tim-uji\.example\.test$/D', $email, $match)
            ? strtoupper($match[1]) : null;
    }

    public static function passwordColumns(object $user, string $hash): array
    {
        // Schema TiDB tim yang diimpor tidak selalu mempunyai remember_token.
        $columns = ['password' => $hash];
        if (property_exists($user, 'remember_token')) {
            $columns['remember_token'] = null;
        }

        return $columns;
    }

    public static function isFixture(object $user, ?string $run = null): bool
    {
        $accountRun = self::runFromEmail($user->email);
        return $accountRun !== null
            && ($run === null || $accountRun === $run)
            && str_ends_with($user->name, ' Dusk '.$accountRun)
            && in_array($user->role, ['pemerintah', 'masyarakat'], true)
            && (bool) $user->is_active
            && ! (bool) ($user->deletion_eligible ?? false);
    }
}
