<?php

namespace Tests\Browser\PBI11;

use Laravel\Dusk\Browser;

class TC01LihatStatusPengajuanTest extends PBI11TestCase
{
    /**
     * ID TC: TC-11-01
     * Skenario: Melihat status pengajuan sendiri.
     * Kondisi awal: Pemilik sudah login dan memiliki pengajuan terkirim.
     * Hasil yang diharapkan: Nomor, status terkini, dan catatan pemeriksaan tampil.
     */
    public function test_owner_can_view_their_own_submission_status(): void
    {
        $this->asApplicant(function (Browser $browser) {
            $browser->assertPathIs('/peta-wilayah');

            $params = ['pengajuan' => $this->fixture['pengajuan']];
            $detail = route('pengajuan.riwayat.show', $params);
            $receipt = route('pengajuan.terkirim', $params);

            $browser->visit(route('pengajuan.riwayat'))
                ->waitFor('a[href="'.$detail.'"]')
                ->click('a[href="'.$detail.'"]')
                ->waitForLocation(parse_url($detail, PHP_URL_PATH))
                ->assertSee('PLTS-PBI11-001')
                ->assertSeeIn('[data-detail-status]', 'Sedang Diperiksa');

            $browser->visit($receipt)
                ->waitForLocation(parse_url($receipt, PHP_URL_PATH))
                ->assertSeeIn('.submission-receipt', 'PLTS-PBI11-001')
                ->assertSeeIn('@status-terkini', 'Diperiksa')
                ->assertSeeIn('[data-status-history]', 'Pengajuan sedang diperiksa.');
        });
    }
}
