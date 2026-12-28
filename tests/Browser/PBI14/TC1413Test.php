<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1413Test extends PBI14TestCase
{
    public function test_tc_14_13_url_bukti_menolak_akun_tanpa_izin_dan_merahasiakan_penyimpanan(): void
    {
        $staff = $this->fixture['unpermitted'];
        $submission = $this->submission('PLTS-UJI-BUKTI-PRIVAT', staff: $staff, withProof: true);
        $storedPath = $submission->bukti()->sole()->path_file;

        $this->browse(function (Browser $browser) use ($staff, $submission, $storedPath) {
            $browser->loginAs($staff)->visit('/');
            $response = $this->verificationRequest($browser, $this->proofPath($submission));

            $this->assertSame(403, $response['status']);
            $this->assertFalse($response['redirected']);
            $this->assertStringNotContainsString($storedPath, $response['body']);
            $this->assertStringNotContainsString('/_pbi13-fixture/proof.png', $response['body']);
        });
    }
}
