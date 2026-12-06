<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1908MengubahTampilanTersimpan
{
    public function test_tc_pbi1908_mengubah_tampilan_tersimpan(): void
    {
        $id = $this->savedView('Pantauan awal', [
            'year' => 2026, 'kabupaten' => '3278', 'kecamatan' => '32.78.01', 'desa' => '32.78.01.1004', 'kondisi' => 'unknown',
        ]);
        $this->browse(function (Browser $browser) use ($id) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')->waitFor('[aria-label="Ubah Pantauan awal"]')
                ->press('[aria-label="Ubah Pantauan awal"]')->waitFor('[data-saved-filters]')
                ->waitUntil('!document.querySelector("#gov-saved-village").disabled')
                ->assertSelected('#gov-saved-village', '32.78.01.1004')
                ->type('#gov-saved-name', 'Hasil terkini')->type('#gov-saved-year', '2025')
                ->select('#gov-saved-district', '')->select('#gov-saved-condition', '')
                ->press('[data-saved-form] [type=submit]')->waitForTextIn('[data-saved-items]', 'Hasil terkini')
                ->assertSeeIn('[data-saved-status]', 'Tampilan diperbarui.');
            $this->assertDatabaseHas('government_dashboard_views', [
                'id' => $id, 'name' => 'Hasil terkini', 'year' => 2025,
                'kabupaten' => null, 'kecamatan' => null, 'desa' => null, 'kondisi' => null,
            ]);
        });
    }
}
