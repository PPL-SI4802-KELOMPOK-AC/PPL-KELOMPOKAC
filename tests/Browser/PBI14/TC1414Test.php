<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1414Test extends PBI14TestCase
{
    public function test_tc_14_14_masyarakat_dan_pemerintah_tanpa_izin_ditolak(): void
    {
        $this->browse(function (Browser $browser) {
            foreach (['society', 'unpermitted'] as $account) {
                $browser->loginAs($this->fixture[$account])->visit('/');
                $response = $this->verificationRequest($browser, self::VERIFICATION);

                $this->assertSame(403, $response['status'], 'Halaman verifikasi terbuka untuk akun '.$account.'.');
                $this->assertFalse($response['redirected']);
            }
        });
    }
}
