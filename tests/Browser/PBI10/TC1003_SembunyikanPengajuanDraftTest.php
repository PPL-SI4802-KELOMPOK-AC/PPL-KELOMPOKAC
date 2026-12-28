<?php

namespace Tests\Browser\PBI10;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC1003_SembunyikanPengajuanDraftTest extends DuskTestCase
{
    use PBI10DuskSupport;

    public function test_draft_tidak_muncul_di_daftar_atau_total(): void
    {
        $account = $this->makeUser();
        $sent = $this->makeSubmission($account['user'], ['ticket' => 'PBI10-TERKIRIM']);
        $draft = $this->submissionWithoutDate($account['user'], 'PBI10-DRAFT-TERSEMBUNYI', 'draft');

        $this->browse(function (Browser $browser) use ($account, $sent, $draft) {
            $this->openHistory($browser, $account);
            $this->assertHistoryVisibility($browser, $sent, $draft)
                ->assertSeeIn('.history-summary-card:first-child .history-summary-value', '1');
        });
    }
}
