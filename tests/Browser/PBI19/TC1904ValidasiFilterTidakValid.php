<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1904ValidasiFilterTidakValid
{
    public function test_tc_pbi1904_validasi_filter_tidak_valid(): void
    {
        $this->fixture['pemerintah']->governmentDashboardViews()->create([
            'name' => 'Wilayah lama', 'normalized_name' => 'wilayah lama', 'kabupaten' => '3299',
        ]);
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script(<<<'JS'
                window.invalidSavedView = null;
                fetch('/pemerintah/dashboard/tampilan', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('[data-saved-form] [name=_token]').value,
                    },
                    body: JSON.stringify({ name: 'Hierarki salah', kabupaten: '3279', kecamatan: '32.78.01', desa: '32.78.01.1004' }),
                }).then(async response => window.invalidSavedView = [response.status, Object.keys((await response.json()).errors ?? {})]);
                JS);
            $browser->waitUntil('window.invalidSavedView !== null')
                ->assertScript('window.invalidSavedView[0]', 422)
                ->assertScript('window.invalidSavedView[1].includes("kecamatan")', true);
            $this->assertDatabaseMissing('government_dashboard_views', ['name' => 'Hierarki salah']);
            $browser->click('[data-saved-list] summary')->waitFor('[aria-label="Buka Wilayah lama"]')
                ->press('[aria-label="Buka Wilayah lama"]')
                ->waitForTextIn('[data-saved-warning]', 'Konfigurasi tersimpan sudah kedaluwarsa.')
                ->assertSelected('#gov-saved-district', '3299')->assertQueryStringMissing('kabupaten');
            $this->assertDatabaseHas('government_dashboard_views', ['name' => 'Wilayah lama', 'kabupaten' => '3299']);
            $browser
                ->select('#gov-saved-district', '')->press('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-status]', 'Tampilan diperbarui.');
            $this->assertDatabaseHas('government_dashboard_views', ['normalized_name' => 'wilayah lama', 'kabupaten' => null]);
        });
    }
}
