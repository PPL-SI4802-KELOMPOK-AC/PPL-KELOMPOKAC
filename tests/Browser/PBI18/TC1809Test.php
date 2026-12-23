<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1809Test extends PBI18TestCase
{
    /** TC-18-09 · Dua perubahan berbeda untuk pengajuan yang sama */
    public function test_tc_18_09_two_changes_for_one_submission_stay_distinct(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->saveAndApply($browser)
                ->waitForTextIn('@status-pengajuan', 'Diverifikasi');
            $this->saveAndApply($browser)
                ->waitForTextIn('@status-pengajuan', 'Diproses');
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '2 belum dibaca')
                ->assertSeeIn('@entri-notifikasi', $this->ticketNumber().' · Diproses')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi')->clickLink($this->ticketNumber().' · Diverifikasi')
                ->assertSee('Diverifikasi');
        });
        $this->assertSame(2, DB::table('notifikasi')->where('pengajuan_id', $id)->distinct()->count('riwayat_status_id'));
    }
}
