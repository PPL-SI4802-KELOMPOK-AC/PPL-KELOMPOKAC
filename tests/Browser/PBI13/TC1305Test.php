<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1305Test extends PBI13TestCase
{
    public function test_tc_13_05_petugas_yang_ditugaskan_melihat_lokasi_dan_membuka_bukti(): void
    {
        $staff = $this->fixture['first'];
        $submission = $this->submission('PLTS-UJI-001', staff: $staff, withProof: true);
        $proofUrl = $this->proofPath($submission);

        $this->browse(function (Browser $browser) use ($staff, $submission, $proofUrl) {
            $browser->loginAs($staff)->visit(self::QUEUE.'/'.$submission->id)
                ->assertSee('Kampung Uji, Mekarjaya, Kabupaten Bandung, Jawa Barat')
                ->assertAttribute('.inspection-gallery img', 'src', $this->baseUrl().$proofUrl)
                ->click('.inspection-gallery a');

            $driver = $browser->driver;
            $originalWindow = $driver->getWindowHandle();
            $browser->waitUsing(5, 100, fn () => count($driver->getWindowHandles()) === 2);
            $proofWindow = array_values(array_diff($driver->getWindowHandles(), [$originalWindow]))[0];
            try {
                $driver->switchTo()->window($proofWindow);
                $browser->waitForLocation('/_pbi13-fixture/proof.png')
                    ->waitUntil('document.querySelector("img")?.naturalWidth === 1');
            } finally {
                $driver->close();
                $driver->switchTo()->window($originalWindow);
            }
        });
    }
}
