<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0607PilihanWilayahTidakCocokDitolakTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-07: desa Garut tidak boleh dipasangkan dengan kabupaten Bogor. */
    public function test_tc_06_07_mismatched_administration(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $this->submitInvalid($browser, ['kabupaten' => '3201'], 'Desa/kelurahan harus sesuai dengan kecamatan dan kabupaten/kota yang dipilih.');
            $browser->screenshot('TC0607PilihanWilayahTidakCocokDitolakTest');
        });
    }
}
