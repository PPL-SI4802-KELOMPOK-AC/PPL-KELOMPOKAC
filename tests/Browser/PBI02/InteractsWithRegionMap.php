<?php

namespace Tests\Browser\PBI02;

use Facebook\WebDriver\Remote\DriverCommand;
use Laravel\Dusk\Browser;

trait InteractsWithRegionMap
{
    protected function openMap(Browser $browser, bool $tilesReady = true): void
    {
        $browser->resize(1920, 1400)->visit('/peta-wilayah');
        $browser->waitUntil('document.querySelector("[data-map-data-state]")?.dataset.mapDataState === "ready"', 20);
        $browser->assertAttribute('[data-boundary-state]', 'data-boundary-state', 'ready');
        $browser->assertSee('Peta Wilayah Jawa Barat');
        if ($tilesReady) {
            $browser->waitUntil('document.querySelector("[data-map-panel]").dataset.state === "ready"', 20);
        }
        $browser->scrollIntoView('[data-region-map]')->pause($this->stepPause());
    }

    protected function mapData(Browser $browser): array
    {
        $response = $browser->driver->executeAsyncScript(
            'const done = arguments[arguments.length - 1]; fetch("/peta-wilayah/data?zoom=19", {headers:{Accept:"application/json"}}).then(async r => done({status:r.status, body:await r.json()})).catch(e => done({status:0, error:String(e)}));'
        );
        $this->assertSame(200, $response['status']);

        return $response['body'];
    }

    /** Klik titik yang benar-benar berada di dalam polygon, bukan tengah bounding box. */
    protected function clickArea(Browser $browser, string $selector): void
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
