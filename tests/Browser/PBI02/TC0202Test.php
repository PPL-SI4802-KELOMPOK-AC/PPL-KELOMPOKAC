<?php

namespace Tests\Browser\PBI02;

use Facebook\WebDriver\Remote\DriverCommand;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0202Test */
class TC0202Test extends PBI02TestCase
{
    /** TC-01-02 | Normal: klik area Mekarjaya dan baca ringkasan wilayah. */
    public function test_tc_01_02_pilih_area_mekarjaya(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openMap($browser);
            $this->clickArea($browser, '.district-area[data-area-code="3205"]');
            $browser->waitFor('.village-area[data-area-code="32.05.21.2003"]', 20)
                ->waitUntil('document.querySelector("[data-map-data-state]").dataset.mapDataState === "ready"', 20)
                ->assertAttribute('.village-area[data-area-code="32.05.21.2003"]', 'fill', '#c53d48');
            $this->clickArea($browser, '.village-area[data-area-code="32.05.21.2003"]');
            $browser->waitForTextIn('#map-detail-title', 'Mekarjaya', 15)
                ->assertPresent('.selected-area')
                ->assertSeeIn('[data-map-detail]', 'SUKARESMI')
                ->assertSeeIn('[data-map-detail]', 'KABUPATEN GARUT')
                ->assertSeeIn('[data-map-detail]', '25 keluarga')
                ->assertSeeIn('[data-map-detail]', '2024')
                ->assertPresent('[data-map-rows] tr.is-selected[data-id="'.$this->fixture['id'].'"]');
            $this->capture($browser, 'TC-01-02-area-mekarjaya-aktif');
        });
    }

    /** Klik titik yang benar-benar berada di dalam polygon, bukan tengah bounding box. */
    private function clickArea(Browser $browser, string $selector): void
    {
        $browser->scrollIntoView('[data-region-map]')->pause(max(500, $this->stepPause()));
        $point = $browser->driver->executeScript(<<<'JS'
            const path = document.querySelector(arguments[0]);
            const box = path.getBBox(), matrix = path.getScreenCTM();
            for (let y = .05; y < 1; y += .05) for (let x = .05; x < 1; x += .05) {
                const p = new DOMPoint(box.x + box.width*x, box.y + box.height*y).matrixTransform(matrix);
                const xPixel = Math.round(p.x), yPixel = Math.round(p.y);
                if (document.elementFromPoint(xPixel, yPixel) === path) return {x: xPixel, y: yPixel};
            }
            return null;
            JS, [$selector]);
        $this->assertNotNull($point, 'Area tidak mempunyai titik klik yang terlihat: '.$selector);
        $browser->driver->execute(DriverCommand::ACTIONS, ['actions' => [[
            'type' => 'pointer', 'id' => 'pbi02-mouse', 'parameters' => ['pointerType' => 'mouse'],
            'actions' => [
                ['type' => 'pointerMove', 'duration' => min(600, $this->stepPause()), 'origin' => 'viewport', 'x' => $point['x'], 'y' => $point['y']],
                ['type' => 'pointerDown', 'button' => 0], ['type' => 'pointerUp', 'button' => 0],
            ],
        ]]]);
        $browser->pause($this->stepPause());
    }
}
