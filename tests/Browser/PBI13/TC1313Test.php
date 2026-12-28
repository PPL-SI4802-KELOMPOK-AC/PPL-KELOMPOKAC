<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1313Test extends PBI13TestCase
{
    public function test_tc_13_13_bukti_milik_penugasan_petugas_lain_ditolak(): void
    {
        $submission = $this->submission('PLTS-UJI-001', staff: $this->fixture['first'], withProof: true);
        $proofUrl = $this->proofPath($submission);

        $this->browse(function (Browser $browser) use ($submission, $proofUrl) {
            $browser->loginAs($this->fixture['second'])->visit(self::QUEUE.'/'.$submission->id)
                ->assertSee('1 berkas tercatat')->assertDontSee(self::PROOF_NAME)->assertMissing('.inspection-gallery a');
            $this->startRequest($browser, $proofUrl);
            $response = $this->readResponse($browser);
            $this->assertSame(403, $response['status']);
            $this->assertFalse($response['redirected']);
            $this->assertStringNotContainsString('private/fixture/', $response['body']);
            $this->assertStringNotContainsString('/_pbi13-fixture/proof.png', $response['body']);
        });
    }
}
