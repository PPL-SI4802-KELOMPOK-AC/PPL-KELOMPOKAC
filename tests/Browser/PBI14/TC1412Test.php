<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1412Test extends PBI14TestCase
{
    public function test_tc_14_12_petugas_lain_tidak_bisa_membuka_detail_mengubah_draf_atau_membuka_bukti(): void
    {
        $submission = $this->job(withProof: true);
        $this->seedResult($submission);
        $draftBefore = (array) $this->verificationResult($submission)->sole();
        $detailPath = $this->detailPath($submission);

        $this->browse(function (Browser $browser) use ($submission, $detailPath) {
            $browser->loginAs($this->fixture['second'])->visit(self::VERIFICATION)
                ->assertSee('Belum ada pekerjaan')
                ->assertDontSee($submission->nomor_tiket);

            $responses = [
                $this->verificationRequest($browser, $detailPath),
                $this->verificationRequest($browser, $detailPath.'/draf', 'PUT', ['outcome' => self::INELIGIBLE]),
                $this->verificationRequest($browser, $this->proofPath($submission)),
            ];

            foreach ($responses as $response) {
                $this->assertSame(403, $response['status']);
                $this->assertFalse($response['redirected']);
                $this->assertStringNotContainsString($submission->nomor_tiket, $response['body']);
                $this->assertStringNotContainsString(self::PROOF_NAME, $response['body']);
                $this->assertStringNotContainsString('Alasan draf awal.', $response['body']);
            }
        });

        $this->assertSame($draftBefore, (array) $this->verificationResult($submission)->sole());
    }
}
