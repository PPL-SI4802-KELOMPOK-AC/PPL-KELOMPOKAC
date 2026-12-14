<?php

namespace Tests\Browser\PBI06;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0608AksesTanpaLoginTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-08: tamu diarahkan ke login. */
    public function test_tc_06_08_guest_redirected_to_login(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/pengajuan/lokasi')->waitForLocation('/login')
                ->assertPathIs('/login')->assertPresent('input[name="email"]');
            $this->assertDatabaseCount('pengajuan_plts', 0);
            $this->assertDatabaseCount('lokasi_pengajuan', 0);
            $browser->screenshot('TC0608AksesTanpaLoginTest');
        });
    }
}
