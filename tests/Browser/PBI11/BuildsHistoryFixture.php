<?php

namespace Tests\Browser\PBI11;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use RuntimeException;

trait BuildsHistoryFixture
{
    private function rebuildFixture(): array
    {
        $this->resetFixtureDatabase();
        $this->createUserAndRegionTables();
        $this->createSubmissionTables();
        $this->createDetailTables();

        $owner = $this->createFixtureUser(
            'Pemohon PBI11',
            'pemohon-pbi11@example.test'
        );

        $other = $this->createFixtureUser(
            'Pemohon Lain PBI11',
            'pemohon-lain-pbi11@example.test'
        );

        $pengajuan = $this->createHistorySubmission($owner->id, [
            'nomor_tiket' => 'PLTS-PBI11-001',
            'ringkasan_pengajuan' => 'Pengajuan PLTS Desa Uji',
            'status_terkini' => 'diperiksa',
            'status_diperbarui_pada' => '2026-11-17 09:00:00',
        ]);

        $pengajuanLain = $this->createHistorySubmission($other->id, [
            'nomor_tiket' => 'PLTS-PBI11-002',
            'ringkasan_pengajuan' => 'Pengajuan PLTS Desa Lain',
            'status_terkini' => 'diajukan',
            'status_diperbarui_pada' => '2026-11-17 08:00:00',
        ]);

        $this->seedLocations($pengajuan, $pengajuanLain);

        $this->seedHistory([$pengajuan, $pengajuanLain], [$owner, $other]);

        return compact(
            'owner',
            'other',
            'pengajuan',
            'pengajuanLain'
        );
    }

    private function resetFixtureDatabase(): void
    {
        $connection = DB::connection();
        $path = $connection->getDatabaseName();
        $directory = realpath(__DIR__.'/.runtime');

        if (
            $connection->getDriverName() !== 'sqlite'
            || ! $directory
            || realpath(dirname($path)) !== $directory
            || ! preg_match(
                '/^pbi11-dusk-[a-f0-9]+\.sqlite$/',
                basename($path)
            )
        ) {
            throw new RuntimeException(
                'PBI-11 hanya boleh menggunakan SQLite uji terisolasi.'
            );
        }

        Schema::disableForeignKeyConstraints();

        foreach ([
            'verification_results',
            'bukti_pengajuan',
            'riwayat_status_pengajuan',
            'lokasi_pengajuan',
            'pengajuan_plts',
            'wilayah',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    private function createHistorySubmission(int $ownerId, array $attributes): int
    {
        return DB::table('pengajuan_plts')->insertGetId([
            'user_id' => $ownerId,
            'wilayah_id' => null,
            ...$attributes,
        ]);
    }
}
