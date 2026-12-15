<?php

namespace Tests\Browser\PBI02;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;

final class TC01_05Test extends PBI02TestCase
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
                $browser->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "error"', 20);
                $browser->assertSeeIn('[data-map-status]', 'peta dasar gagal dimuat');
                $browser->assertSeeIn('[data-map-status]', 'Periksa koneksi internet');
                $browser->assertVisible('[data-map-retry]');
                $browser->assertAttribute('[data-region-map]', 'aria-busy', 'false');
                $browser->assertSeeIn('[data-map-rows]', 'Mekarjaya');
                $browser->assertPresent('.leaflet-control-zoom');
                $this->capture($browser, 'TC-01-05-tile-gagal');
                // Hanya jaringan tile yang diputus, data wilayah tetap benar-benar dimuat.
                $devTools->execute('Network.setBlockedURLs', ['urls' => []]);
                $this->retryTiles($browser);
            } finally {
                $devTools->execute('Network.setBlockedURLs', ['urls' => []]);
                $devTools->execute('Network.disable');
            }
        });
    }

    private function retryTiles(Browser $browser): void
    {
        $browser->scrollIntoView('[data-map-retry]')->pause($this->stepPause());
        $browser->click('[data-map-retry]');
        $browser->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "ready"', 20);
        $browser->assertSeeIn('[data-map-status]', 'Peta dasar siap dijelajahi');
        $browser->assertMissing('[data-map-retry]');
        $this->capture($browser, 'TC-01-05-tile-pulih-setelah-retry');
    }
}
