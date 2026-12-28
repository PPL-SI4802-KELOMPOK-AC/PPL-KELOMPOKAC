<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0603AlamatKosongDitolakTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-03: alamat wajib diisi. */
    public function test_tc_06_03_empty_address(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $this->submitInvalid($browser, ['alamat' => ''], 'Alamat/kampung wajib diisi.');
            $browser->screenshot('TC0603AlamatKosongDitolakTest');
        });
    }
}
