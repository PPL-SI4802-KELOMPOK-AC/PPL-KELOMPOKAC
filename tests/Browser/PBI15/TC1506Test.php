<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1506Test extends PBI15TestCase
{
    public function test_tc_15_06_duplicate_submission_creates_one_history_entry(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->postFromBrowser($browser, $id, expected: [200, 422]);
            $browser->refresh()->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-tindak-lanjut"]\').length', 1);
        });
        $this->assertState($id, 'diverifikasi', 1);
    }
}
