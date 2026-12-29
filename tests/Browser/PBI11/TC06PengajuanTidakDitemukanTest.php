<?php

namespace Tests\Browser\PBI11;

use Laravel\Dusk\Browser;

class TC06PengajuanTidakDitemukanTest extends PBI11TestCase
{
    /**
     * ID TC: TC-11-06
     * Skenario: Pengguna membuka pengajuan yang tidak ditemukan.
     * Kondisi awal: Pengguna sudah login.
     * Hasil yang diharapkan: Sistem menampilkan halaman 404.
     */
    public function test_nonexistent_submission_returns_404(): void
    {
        $this->asApplicant(function (Browser $browser) {
            $browser->assertPathIs('/peta-wilayah');

            $missing = random_int(100000000, 2000000000);
            $this->assertDatabaseMissing('pengajuan_plts', ['id' => $missing]);
            $browser->visit('/pengajuan/lokasi/terkirim/'.$missing)->pause(2000)
                ->assertDontSee($this->fixture['ticket']);

            $this->assertSame(
                404,
                $browser->driver->executeScript(
                    'return window.performance.getEntriesByType("navigation")[0].responseStatus'
                )
            );
        });
    }
}
