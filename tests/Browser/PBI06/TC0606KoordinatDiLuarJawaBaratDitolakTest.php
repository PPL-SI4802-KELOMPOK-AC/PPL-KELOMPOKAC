<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0606KoordinatDiLuarJawaBaratDitolakTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-06: titik numerik valid tetapi berada di luar Jawa Barat. */
    public function test_tc_06_06_outside_west_java(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $this->submitInvalid($browser, ['latitude' => '-7.2575', 'longitude' => '112.7521'], 'Pilih titik lokasi di wilayah Jawa Barat.');
            $browser->screenshot('TC0606KoordinatDiLuarJawaBaratDitolakTest');
        });
    }
}
