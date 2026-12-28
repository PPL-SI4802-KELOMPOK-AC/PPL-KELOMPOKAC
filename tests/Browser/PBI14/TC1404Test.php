<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1404Test extends PBI14TestCase
{
    public function test_tc_14_04_perubahan_disimpan_pada_draf_yang_sama(): void
    {
        $submission = $this->job();
        $draftId = $this->seedResult($submission);
        $reason = 'Dokumen lokasi perlu diperbarui.';

        $this->browse(function (Browser $browser) use ($submission, $reason) {
            $this->loginAsVerifier($browser, $submission)
                ->assertSelected('outcome', self::ELIGIBLE)
                ->select('outcome', self::INELIGIBLE)
                ->type('reason', $reason)
                ->press('Simpan draf')
                ->waitForText('Draf hasil verifikasi berhasil disimpan.')
                ->assertSelected('outcome', self::INELIGIBLE)
                ->assertInputValue('reason', $reason);
        });

        $draft = $this->verificationResult($submission)->sole();
        $this->assertSame($draftId, $draft->id);
        $this->assertSame(self::INELIGIBLE, $draft->outcome);
        $this->assertSame($reason, $draft->reason);
        $this->assertFalse((bool) $draft->is_final);
        $this->assertNull($draft->finalized_at);
    }
}
