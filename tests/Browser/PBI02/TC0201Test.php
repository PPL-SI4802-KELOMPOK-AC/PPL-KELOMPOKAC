<?php

namespace Tests\Browser\PBI02;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0201Test */
class TC0201Test extends PBI02TestCase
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
            $this->assertSame(1, $data['summary']['total']);
            $this->assertSame(1, $data['summary']['located']);
            $this->assertCount(1, $data['features']);
            $this->assertSame('village', $data['features'][0]['type']);
            $record = $data['features'][0]['record'];
            $this->assertSame('Mekarjaya', $record['name']);
            $this->assertSame($this->fixture['id'], $record['id']);
            $this->assertEquals($this->fixture['coordinates'], $record['location']['coordinates']);
            $this->assertArrayNotHasKey('created_by', $record);
            $browser->assertCount('.district-area', 27)
                ->assertAttribute('.district-area[data-area-code="3205"]', 'fill', '#c53d48')
                ->assertSeeIn('[data-map-rows]', 'Mekarjaya')
                ->assertSeeIn('[data-map-stat="affected_kk"]', '25')
                ->assertPresent('.province-mask');
            $browser->assertScript('document.querySelector(".leaflet-tile-loaded").naturalWidth', 256);
            $this->capture($browser, 'TC-01-01-peta-koordinat-valid');
        });
    }
}
