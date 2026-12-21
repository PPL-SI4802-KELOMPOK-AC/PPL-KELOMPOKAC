<?php

namespace Tests\Browser\PBI22;

use Laravel\Dusk\Browser;

class TC2214Test extends PBI22TestCase
{
    public function test_membuka_ulang_draf_menghitung_perubahan_sumber(): void
    {
        $region = $this->fixtureRegion();
        $draft = $this->seedDraft([
            'kabupaten' => $region['district'], 'status_filter' => 'diperiksa',
            'periode_awal' => '2026-12-15', 'periode_akhir' => '2026-12-15',
        ]);
        $criteria = $draft->fresh()->getRawOriginal();

        $this->browse(function (Browser $browser) use ($region, $draft) {
            $path = '/pemerintah/laporan/'.$draft->id;
            $this->signIn($browser, path: $path);
            $browser->assertSee('Status pengajuan: Diperiksa');
            $before = $this->reportNumber($browser, 'count', 'pengajuan');

            // Tambah satu pengajuan bertanda khusus tanpa mengubah data tim.
            $this->seedMultiHistorySubmissionFixture($region);
            $browser->clickLink('Daftar draf')->waitForText('Draf laporan saya', 30)
                ->clickLink($draft->judul)->waitForLocation($path, 30)
                ->pause($this->stepPauseMs());
            $this->assertSame($before + 1, $this->reportNumber($browser, 'count', 'pengajuan'));
            $this->assertSame($before + 1, $this->reportNumber($browser, 'total', 'pengajuan'));
        });

        $this->assertSame($criteria, $draft->fresh()->getRawOriginal());
    }
}
