<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1403Test extends PBI14TestCase
{
    public function test_tc_14_03_draf_tersimpan_dan_dapat_dibuka_kembali(): void
    {
        $submission = $this->job();
        $reason = 'Perlu memeriksa lokasi bersama pengusul.';

        $this->browse(function (Browser $browser) use ($submission, $reason) {
            $this->loginAsVerifier($browser, $submission)
                ->select('outcome', self::INELIGIBLE)
                ->type('reason', $reason)
                ->press('Simpan draf')
                ->waitForText('Draf hasil verifikasi berhasil disimpan.')
                ->visit(self::VERIFICATION)
                ->assertSee($submission->nomor_tiket)
                ->visit($this->detailPath($submission))
                ->assertSelected('outcome', self::INELIGIBLE)
                ->assertInputValue('reason', $reason);
        });

        $draft = $this->verificationResult($submission)->sole();
        $this->assertSame(self::INELIGIBLE, $draft->outcome);
        $this->assertSame($reason, $draft->reason);
        $this->assertFalse((bool) $draft->is_final);
        $this->assertNull($draft->finalized_at);
    }
}
