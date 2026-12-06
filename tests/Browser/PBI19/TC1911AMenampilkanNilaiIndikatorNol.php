<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1911AMenampilkanNilaiIndikatorNol
{
    public function test_tc_pbi1911a_menampilkan_nilai_indikator_nol(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '?kabupaten=3279');
            $browser->press('Simpan Tampilan')->type('#gov-saved-name', 'Kabupaten tanpa data')
                ->press('[data-saved-form] [type=submit]')
                ->waitFor('[aria-label="Buka Kabupaten tanpa data"]');
            $this->assertDatabaseHas('government_dashboard_views', [
                'name' => 'Kabupaten tanpa data', 'kabupaten' => '3279', 'year' => null,
                'kecamatan' => null, 'desa' => null, 'kondisi' => null,
            ]);
            $browser->press('Reset');
            $this->ready($browser);
            $browser->press('[aria-label="Buka Kabupaten tanpa data"]')
                ->waitUntil('new URLSearchParams(location.search).get("kabupaten") === "3279"');
            $this->ready($browser);
            $browser->assertSelected('#dashboard-district', '3279')
                ->assertSeeIn('[data-gov-metric="submitted"]', '0')->assertVisible('[data-gov-empty]');
        });
    }
}
