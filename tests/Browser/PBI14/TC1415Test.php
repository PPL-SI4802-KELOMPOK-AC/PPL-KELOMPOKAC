<?php

namespace Tests\Browser\PBI14;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1415Test extends PBI14TestCase
{
    public function test_tc_14_15_finalisasi_draf_mempertahankan_isi_dan_referensi_penugasan(): void
    {
        $submission = $this->job();
        $this->seedResult($submission);
        $draft = $this->verificationResult($submission)->sole();
        $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $submission->id);
        $assignmentBefore = (array) $assignment->sole();

        $this->browse(function (Browser $browser) use ($submission, $draft) {
            $this->loginAsVerifier($browser, $submission)
                ->assertSelected('outcome', $draft->outcome)
                ->assertInputValue('reason', $draft->reason)
                ->assertInputValue('notes', $draft->notes);

            $this->confirmAction($browser, 'Finalkan hasil');
            $browser->waitForText('Hasil verifikasi berhasil difinalkan.');
        });

        $result = $this->verificationResult($submission)->sole();
        $this->assertFinalResult($submission, $draft->outcome, $draft->reason);
        $this->assertSame($draft->id, $result->id);
        $this->assertSame($draft->notes, $result->notes);
        $this->assertSame($assignmentBefore, (array) $assignment->sole());
    }
}
