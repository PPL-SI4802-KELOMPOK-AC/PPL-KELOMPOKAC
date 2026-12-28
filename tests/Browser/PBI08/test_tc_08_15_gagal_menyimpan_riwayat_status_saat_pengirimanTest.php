<?php

namespace Tests\Browser\PBI08;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\DuskTestCase;

class test_tc_08_15_gagal_menyimpan_riwayat_status_saat_pengirimanTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-15
     * Skenario: Gagal menyimpan riwayat status saat pengiriman.
     * Jenis: Exception.
     * Hasil yang diharapkan: Respons 503; transaksi dibatalkan;
     * status dan nomor draft tetap, serta riwayat tidak tercatat.
     */
    public function test_tc_08_15_gagal_menyimpan_riwayat_status_saat_pengiriman(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $this->assertDraftSurvives('15', function ($user, $draft) {
            $failureInjected = false;

            // Simulasikan kegagalan saat query insert riwayat dijalankan.
            // Exception terjadi di dalam transaksi agar perubahan status
            // dan nomor pengajuan dapat diuji rollback-nya.
            DB::listen(function (QueryExecuted $query) use (&$failureInjected) {
                if (
                    ! $failureInjected
                    && str_contains(
                        strtolower($query->sql),
                        'riwayat_status_pengajuan'
                    )
                ) {
                    $failureInjected = true;

                    throw new QueryException(
                        $query->connection->getName(),
                        $query->sql,
                        $query->bindings,
                        new PDOException('Simulasi kegagalan insert riwayat')
                    );
                }
            });

            $response = $this->postSubmission($user, $draft);

            $response->assertStatus(503)
                ->assertSee('Database belum tersedia')
                ->assertSee('Database belum dapat diakses');

            $this->assertTrue($failureInjected);
        });
    }
}