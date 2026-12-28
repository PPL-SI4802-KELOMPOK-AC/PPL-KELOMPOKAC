<?php

namespace Tests\Browser\PBI14;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1408Test extends PBI14TestCase
{
    public function test_tc_14_08_hapus_draf_mempertahankan_pengajuan_penugasan_lokasi_dan_bukti(): void
    {
        $submission = $this->job(withProof: true);
        $this->seedResult($submission);
        $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $submission->id);
        $assignmentBefore = (array) $assignment->sole();
        $locationBefore = $submission->lokasi()->sole()->getAttributes();
        $proofBefore = $submission->bukti()->sole()->getAttributes();

        $this->browse(function (Browser $browser) use ($submission) {
            $this->loginAsVerifier($browser, $submission);
            $this->confirmAction($browser, 'Hapus draf');
            $browser->waitForText('Draf hasil verifikasi berhasil dihapus.')
                ->assertDontSee('Hapus draf');
        });

        $this->assertFalse($this->verificationResult($submission)->exists());
        $this->assertSame($submission->status_terkini, $submission->fresh()->status_terkini);
        $this->assertSame($assignmentBefore, (array) $assignment->sole());
        $this->assertSame($locationBefore, $submission->lokasi()->sole()->getAttributes());
        $this->assertSame($proofBefore, $submission->bukti()->sole()->getAttributes());
    }
}
