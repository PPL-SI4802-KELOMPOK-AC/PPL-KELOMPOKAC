<?php

namespace Tests\Browser\PBI02;

use Laravel\Dusk\Browser;

final class TC01_01Test extends PBI02TestCase
{
    /**
     * TC-01-01 | Normal: wilayah berkoordinat valid dimuat tanpa kesalahan.
     * Versi aplikasi memakai area berwarna; koordinat tetap diperiksa pada API asli.
     */
    public function test_tc_01_01_peta_dan_koordinat_valid(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openMap($browser);
            $data = $this->mapData($browser);
            $this->assertOnlyMekarjayaLocated($data, 0);
            $this->assertSame('village', $data['features'][0]['type']);
            $record = $data['features'][0]['record'];
            $this->assertSame('Mekarjaya', $record['name']);
            $this->assertEquals($this->fixture['coordinates'], $record['location']['coordinates']);
            $this->assertArrayNotHasKey('created_by', $record);
            $browser->assertCount('.district-area', 27);
            $browser->assertAttribute('.district-area[data-area-code="3205"]', 'fill', '#c53d48');
            $browser->assertSeeIn('[data-map-rows]', 'Mekarjaya');
            $browser->assertSeeIn('[data-map-stat="affected_kk"]', '25');
            $browser->assertPresent('.province-mask');
            $browser->assertScript('document.querySelector(".leaflet-tile-loaded").naturalWidth', 256);
            $this->capture($browser, 'TC-01-01-peta-koordinat-valid');
        });
    }
}
