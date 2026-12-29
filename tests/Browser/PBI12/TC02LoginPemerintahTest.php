<?php

namespace Tests\Browser\PBI12;

use Laravel\Dusk\Browser;

class TC02LoginPemerintahTest extends PBI12TestCase
{
    /** TC-PBI12-02: Login berhasil sebagai Pemerintah. */
    public function test_tc_pbi12_02_login_pemerintah(): void
    {
        $this->withFreshSession(function (Browser $browser) {
            $this->login($browser, $this->fixture['pemerintah']);

            $browser->assertPathIs('/pemerintah/wilayah');
        });
    }
}
