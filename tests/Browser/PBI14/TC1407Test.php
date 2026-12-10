<?php

namespace Tests\Browser\PBI14;

use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;

final class TC1407Test extends PBI14TestCase
{
    public function test_tc_14_07_hasil_tidak_layak_dengan_alasan_tersimpan_dan_baca_saja(): void
    {
        $submission = $this->job();
        $reason = 'Lokasi tidak memenuhi syarat pembangunan PLTS.';

        $this->browse(function (Browser $browser) use ($submission, $reason) {
            $this->loginAsVerifier($browser, $submission);
            $this->finalize($browser, $submission, self::INELIGIBLE, $reason);
            $this->assertFinalResult($submission, self::INELIGIBLE, $reason);

            $finalizedAt = Carbon::parse($this->verificationResult($submission)->value('finalized_at'))
                ->locale('id')->translatedFormat('d M Y, H:i');
            $browser->refresh()
                ->assertSee('Hasil telah difinalkan')
                ->assertSee('Tidak layak')
                ->assertSee($reason)
                ->assertSeeIn('.inspection-verdict', $finalizedAt)
                ->assertMissing('#outcome')
                ->assertMissing('#reason')
                ->assertSeeIn('.inspection-verdict', $this->fixture['first']->name);
        });
    }
}
