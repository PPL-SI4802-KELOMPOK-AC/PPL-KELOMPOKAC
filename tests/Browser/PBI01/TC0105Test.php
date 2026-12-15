<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0105Test */
class TC0105Test extends PBI01TestCase
{
    /** TC-17-05 | Pengecualian: lintang >90 dan bujur >180 ditolak. */
    public function test_tc_17_05_koordinat_tidak_valid(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->typeSlowly('latitude', '91', $this->typingPause())->pause($this->stepPause())
                ->typeSlowly('longitude', '181', $this->typingPause())->pause($this->stepPause())->click('[data-save]')
                ->waitForTextIn('#error-latitude', 'Masukkan angka antara -90 dan 90')
                ->assertSeeIn('#error-longitude', 'Masukkan angka antara -180 dan 180')
                ->assertAttribute('#longitude', 'aria-invalid', 'true')->pause($this->stepPause());
            $this->capture($browser, 'TC-17-05-validasi-koordinat');
            $browser->click('[data-cancel]')->waitForDialog()->pause($this->stepPause())->acceptDialog();
        });
        $this->assertDatabaseCount('wilayah', 2);
    }
}
