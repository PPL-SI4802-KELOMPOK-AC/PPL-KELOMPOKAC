<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1502Test extends PBI15TestCase
{
    /** TC-15-02 · Baca draf dan riwayat */
    public function test_tc_15_02_baca_draf_dan_riwayat(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->transitionEvent($id, 'diajukan', 'diperiksa');
        $this->transitionEvent($id, 'diperiksa', 'diverifikasi', '2026-12-01 10:00:00');
        $note = 'Catatan survei internal';

        $this->browse(function (Browser $browser) use ($id, $note) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', $note)->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->clickLink('Kembali ke daftar tindak lanjut')->waitForLink('PLTS-UJI-1')
                ->assertSee('Draf tersimpan')->clickLink('PLTS-UJI-1')->waitFor('@ringkasan-draf')
                ->assertSee('PLTS-UJI-1')->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@ringkasan-draf', 'Diverifikasi → Diproses')->assertSeeIn('@ringkasan-draf', $note)
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diajukan → Diperiksa')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diperiksa → Diverifikasi')
                ->assertDontSeeIn('@riwayat-tindak-lanjut', $note)
                ->loginAs($this->fixture['society'])->visit('/pengajuan/riwayat/'.$id)
                ->assertSee('PLTS-UJI-1')->assertSee('Diperiksa')->assertSee('Diverifikasi')
                ->assertDontSee('Dalam Proses')->assertDontSee('Diproses')->assertDontSee($note);
        });

        $this->assertState($id, 'diverifikasi', 2);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
