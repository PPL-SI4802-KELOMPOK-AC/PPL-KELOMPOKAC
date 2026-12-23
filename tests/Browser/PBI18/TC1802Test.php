<?php

namespace Tests\Browser\PBI18;

use Laravel\Dusk\Browser;

final class TC1802Test extends PBI18TestCase
{
    /** TC-18-02 · Lihat daftar, detail, dan tautan pengajuan */
    public function test_tc_18_02_lists_newest_and_links_correct_submission(): void
    {
        $older = $this->submission();
        $newer = $this->submission();
        event($this->transitionEvent($older));
        event($this->transitionEvent($newer, next: 'ditolak', at: '2026-12-01 10:00:00'));

        $this->browse(function (Browser $browser) use ($newer) {
            $this->inbox($browser)->assertSeeIn('@entri-notifikasi', $this->ticketNumber(2).' · Ditolak')
                ->assertSeeIn('@entri-notifikasi', '01 Des 2026, 17:00 WIB')
                ->assertSee('01 Des 2026, 16:00 WIB')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi')->clickLink($this->ticketNumber(2).' · Ditolak')
                ->assertSee('Detail Notifikasi')->assertSee('01 Des 2026, 17:00 WIB')
                ->assertSee('Ditolak')->clickLink('Lihat Pengajuan')
                ->assertPathIs('/pengajuan/riwayat/'.$newer)->assertSee($this->ticketNumber(2));
        });
    }
}
