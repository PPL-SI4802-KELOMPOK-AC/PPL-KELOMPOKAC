<?php

namespace Tests\Browser\PBI18;

use Laravel\Dusk\Browser;

final class TC1803Test extends PBI18TestCase
{
    /** TC-18-03 · Tandai sudah dibaca */
    public function test_tc_18_03_read_persists_and_updates_count(): void
    {
        event($this->transitionEvent($this->submission()));
        event($this->transitionEvent($this->submission()));
        $this->browse(function (Browser $browser) {
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '2 belum dibaca')
                ->clickLink('PLTS-UJI-1 · Diverifikasi')->press('Tandai Dibaca')->refresh()
                ->assertSeeIn('@status-baca', 'Sudah dibaca')->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->clickLink('Kembali ke Kotak Masuk')->clickLink('PLTS-UJI-2 · Diverifikasi')
                ->assertSeeIn('@status-baca', 'Belum dibaca');
        });
    }
}
