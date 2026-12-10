<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1409Test extends PBI14TestCase
{
    public function test_tc_14_09_batal_hapus_mempertahankan_seluruh_isi_draf(): void
    {
        $submission = $this->job();
        $this->seedResult($submission);
        $draftBefore = (array) $this->verificationResult($submission)->sole();

        $this->browse(function (Browser $browser) use ($submission, $draftBefore) {
            $this->loginAsVerifier($browser, $submission);
            $this->confirmAction($browser, 'Hapus draf', accept: false);
            $browser->refresh()
                ->assertSelected('outcome', $draftBefore['outcome'])
                ->assertInputValue('reason', $draftBefore['reason'])
                ->assertInputValue('notes', $draftBefore['notes']);
        });

        $this->assertSame($draftBefore, (array) $this->verificationResult($submission)->sole());
    }
}
