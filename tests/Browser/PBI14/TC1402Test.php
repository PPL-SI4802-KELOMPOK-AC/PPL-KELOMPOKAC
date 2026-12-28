<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1402Test extends PBI14TestCase
{
    public function test_tc_14_02_petugas_membuka_lokasi_dan_bukti_melalui_route_berizin(): void
    {
        $submission = $this->job(withProof: true);
        $proofUrl = $this->baseUrl().$this->proofPath($submission);

        $this->browse(function (Browser $browser) use ($submission, $proofUrl) {
            $this->loginAsVerifier($browser, $submission)
                ->assertSee('Peta lokasi')
                ->assertSee('Kampung Uji, Mekarjaya, Kabupaten Bandung, Jawa Barat')
                ->assertAttribute('[data-latitude]', 'data-latitude', '-6.9175')
                ->assertAttribute('[data-longitude]', 'data-longitude', '107.6191')
                ->assertSee(self::PROOF_NAME)
                ->assertAttribute('.inspection-gallery a', 'href', $proofUrl)
                ->assertAttribute('.inspection-gallery img', 'src', $proofUrl);

            $this->assertStringNotContainsString('private/fixture/', $browser->driver->getPageSource());
            $driver = $browser->driver;
            $detailWindow = $driver->getWindowHandle();
            $browser->click('.inspection-gallery a')
                ->waitUsing(5, 100, fn () => count($driver->getWindowHandles()) === 2);
            $proofWindow = array_values(array_diff($driver->getWindowHandles(), [$detailWindow]))[0];

            try {
                $driver->switchTo()->window($proofWindow);
                $browser->waitForLocation('/_pbi13-fixture/proof.png')
                    ->waitUntil('document.querySelector("img")?.naturalWidth === 1');
            } finally {
                $driver->close();
                $driver->switchTo()->window($detailWindow);
            }
        });
    }
}
