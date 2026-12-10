<?php

namespace Tests\Browser\PBI14;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1410Test extends PBI14TestCase
{
    public function test_tc_14_10_finalisasi_ulang_tidak_membuat_hasil_atau_riwayat_duplikat(): void
    {
        $submission = $this->job();
        $history = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $submission->id);

        $this->browse(function (Browser $browser) use ($submission, $history) {
            $this->loginAsVerifier($browser, $submission);
            $this->finalize($browser, $submission, self::ELIGIBLE);
            $firstResult = (array) $this->verificationResult($submission)->sole();
            $historyCount = $history->count();

            $this->finalize($browser, $submission, self::ELIGIBLE);

            $this->assertSame($firstResult, (array) $this->verificationResult($submission)->sole());
            $this->assertSame($historyCount, $history->count());
        });

        $this->assertFinalResult($submission, self::ELIGIBLE);
    }
}
