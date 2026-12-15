<?php

namespace Tests\Browser\PBI02;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0205Test */
class TC0205Test extends PBI02TestCase
{
    /** TC-01-05 | Pengecualian: blokir request tile, pesan gagal muncul, retry pulih. */
    public function test_tc_01_05_tile_gagal_dan_pemulihan(): void
    {
        $this->browse(function (Browser $browser) {
            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Network.enable');
            $devTools->execute('Network.setBlockedURLs', ['urls' => ['*/_pbi02-tiles/*']]);
            try {
                $this->openMap($browser, false);
                $browser->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "error"', 20)
                    ->assertSeeIn('[data-map-status]', 'peta dasar gagal dimuat')
                    ->assertSeeIn('[data-map-status]', 'Periksa koneksi internet')
                    ->assertVisible('[data-map-retry]')
                    ->assertAttribute('[data-region-map]', 'aria-busy', 'false')
                    ->assertSeeIn('[data-map-rows]', 'Mekarjaya')
                    ->assertPresent('.leaflet-control-zoom');
                $this->capture($browser, 'TC-01-05-tile-gagal', '[data-map-status]');
                // Hanya jaringan tile yang diputus, data wilayah tetap benar-benar dimuat.
                $devTools->execute('Network.setBlockedURLs', ['urls' => []]);
                $browser->scrollIntoView('[data-map-retry]')->pause($this->stepPause())->click('[data-map-retry]')
                    ->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "ready"', 20)
                    ->assertSeeIn('[data-map-status]', 'Peta dasar siap dijelajahi')
                    ->assertMissing('[data-map-retry]');
                $this->capture($browser, 'TC-01-05-tile-pulih-setelah-retry');
            } finally {
                $devTools->execute('Network.setBlockedURLs', ['urls' => []]);
                $devTools->execute('Network.disable');
            }
        });
    }
}
