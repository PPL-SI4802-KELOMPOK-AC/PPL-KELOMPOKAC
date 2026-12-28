<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0604LintangBukanAngkaDitolakTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-04: lintang harus berupa angka. */
    public function test_tc_06_04_non_numeric_latitude(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $this->submitInvalid($browser, ['latitude' => 'abc', 'longitude' => '107.6984'], 'Lintang harus berupa angka desimal.');
            $browser->screenshot('TC0604LintangBukanAngkaDitolakTest');
        });
    }
}
