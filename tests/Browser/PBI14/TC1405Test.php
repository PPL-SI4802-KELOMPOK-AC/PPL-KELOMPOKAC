<?php

namespace Tests\Browser\PBI14;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1405Test extends PBI14TestCase
{
    public function test_tc_14_05_petugas_menyetujui_konfirmasi_finalisasi_layak(): void
    {
        $submission = $this->job();

        $this->browse(function (Browser $browser) use ($submission) {
            $this->loginAsVerifier($browser, $submission)->select('outcome', self::ELIGIBLE);
            $this->confirmAction($browser, 'Finalkan hasil');
            $browser->waitForText('Hasil verifikasi berhasil difinalkan.');
        });

        $this->assertFinalResult($submission, self::ELIGIBLE);
    }

    public function test_tc_14_05_finalisasi_menyimpan_verifikator_tanpa_mengubah_status_pengajuan(): void
    {
        $submission = $this->job();
        $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $submission->id)->sole();

        $this->browse(function (Browser $browser) use ($submission, $assignment) {
            $this->loginAsVerifier($browser, $submission);
            $this->finalize($browser, $submission, self::ELIGIBLE);

            $this->assertSame($submission->status_terkini, $submission->fresh()->status_terkini, 'Penerapan ke status pengajuan menjadi tugas PBI-15.');

            $browser->loginAs($this->fixture['coordinator'])
                ->visit(self::QUEUE.'?pengajuan='.$submission->id)
                ->assertDontSee($submission->nomor_tiket);
            $assignmentPath = $this->assignmentPath($submission);
            $reassign = $this->verificationRequest($browser, $assignmentPath, 'PUT', [
                'staff_id' => $this->fixture['second']->id,
                'expected_assignment_id' => $assignment->id,
            ]);
            $release = $this->verificationRequest($browser, $assignmentPath, 'DELETE');
            $this->assertSame(422, $reassign['status']);
            $this->assertSame(422, $release['status']);
        });

        $this->assertFinalResult($submission, self::ELIGIBLE);
        $this->assertSame((array) $assignment, (array) DB::table('inspection_assignments')->where('pengajuan_id', $submission->id)->sole());
    }
}
