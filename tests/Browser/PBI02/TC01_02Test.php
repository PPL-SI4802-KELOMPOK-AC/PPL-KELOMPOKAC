<?php

namespace Tests\Browser\PBI02;

use Laravel\Dusk\Browser;

final class TC01_02Test extends PBI02TestCase
{
    /** TC-01-02 | Normal: klik area Mekarjaya dan baca ringkasan wilayah. */
    public function test_tc_01_02_pilih_area_mekarjaya(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openMap($browser);
            $this->clickArea($browser, '.district-area[data-area-code="3205"]');
            $browser->waitFor('.village-area[data-area-code="32.05.21.2003"]', 20);
            $browser->waitUntil('document.querySelector("[data-map-data-state]").dataset.mapDataState === "ready"', 20);
            $browser->assertAttribute('.village-area[data-area-code="32.05.21.2003"]', 'fill', '#c53d48');
            $this->clickArea($browser, '.village-area[data-area-code="32.05.21.2003"]');
            $browser->waitForTextIn('#map-detail-title', 'Mekarjaya', 15);
            $browser->assertPresent('.selected-area');
            $browser->assertSeeIn('[data-map-detail]', 'SUKARESMI');
            $browser->assertSeeIn('[data-map-detail]', 'KABUPATEN GARUT');
            $browser->assertSeeIn('[data-map-detail]', '25 keluarga');
            $browser->assertSeeIn('[data-map-detail]', '2024');
            $browser->assertPresent('[data-map-rows] tr.is-selected[data-id="'.$this->fixture['id'].'"]');
            $this->capture($browser, 'TC-01-02-area-mekarjaya-aktif');
        });
    }
}
