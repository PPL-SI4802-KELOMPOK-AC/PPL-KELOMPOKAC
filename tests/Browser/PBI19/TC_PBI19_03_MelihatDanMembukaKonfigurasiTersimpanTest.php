<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_03_melihat_dan_membuka_konfigurasi_tersimpan(): void
    {
        $this->savedView('Pantauan tahun 2026', ['year' => 2026]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')
                ->waitForTextIn('[data-saved-items]', 'Pantauan tahun 2026')
                ->assertSeeIn('[data-saved-items]', 'Tahun 2026')
                ->pressForNavigation('[aria-label="Buka Pantauan tahun 2026"]')
                ->waitUntil('new URLSearchParams(location.search).get("year") === "2026"');

            $this->ready($browser);
            $browser->assertSelected('#dashboard-year', '2026')
                ->assertSeeIn('[data-gov-period]', 'Tahun 2026')
                ->assertSeeIn('[data-gov-metric="submitted"]', '2');
        });
    }
}
