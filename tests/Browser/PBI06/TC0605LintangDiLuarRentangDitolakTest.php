<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0605LintangDiLuarRentangDitolakTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-05: lintang berada di luar rentang. */
    public function test_tc_06_05_out_of_range_latitude(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $this->submitInvalid($browser, ['latitude' => '200', 'longitude' => '107.6984'], 'Lintang berada di luar rentang koordinat yang valid.');
            $browser->screenshot('TC0605LintangDiLuarRentangDitolakTest');
        });
    }
}
