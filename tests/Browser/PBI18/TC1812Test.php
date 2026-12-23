<?php

namespace Tests\Browser\PBI18;

use Laravel\Dusk\Browser;

final class TC1812Test extends PBI18TestCase
{
    /** TC-18-12 · Jaga privasi isi dan tujuan tautan */
    public function test_tc_18_12_private_notes_stay_hidden_and_link_is_protected(): void
    {
        $id = $this->submission();
        $note = 'Catatan internal petugas - fixture';
        event($this->transitionEvent($id, note: $note));
        $this->browse(function (Browser $browser) use ($id, $note) {
            $this->inbox($browser)->assertDontSee($note)->clickLink($this->ticketNumber().' · Diverifikasi')
                ->assertDontSee($note)->clickLink('Lihat Pengajuan')
                ->assertPathIs('/pengajuan/riwayat/'.$id)->assertDontSee($note)
                ->loginAs($this->fixture['other'])->visit('/pengajuan/riwayat/'.$id)
                ->assertSee('404')->assertDontSee($this->ticketNumber());
        });
    }
}
