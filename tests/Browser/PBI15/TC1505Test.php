<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1505Test extends PBI15TestCase
{
    /** TC-15-05 · Terapkan transisi sah */
    public function test_tc_15_05_terapkan_transisi_sah(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->transitionEvent($id);
        $note = 'Survei dijadwalkan';

        $this->browse(function (Browser $browser) use ($id, $note) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', $note)->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->assertSee('PLTS-UJI-1')->assertSeeIn('@ringkasan-draf', 'Diverifikasi → Diproses')
                ->assertSeeIn('@ringkasan-draf', $note)
                ->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForTextIn('@status-pengajuan', 'Diproses')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diverifikasi → Diproses')
                ->loginAs($this->fixture['society'])->visit('/pengajuan/riwayat/'.$id)
                ->assertSee('PLTS-UJI-1')->assertSee('Dalam Proses');
        });

        $draft = DB::table('tindak_lanjut_pengajuan')->sole();
        $this->assertNotNull($draft->diterapkan_pada);
        $this->assertEquals($this->fixture['staff']->id, $draft->diterapkan_oleh_id);
        $history = DB::table('riwayat_status_pengajuan')->find($draft->riwayat_status_id);
        $this->assertSame('diverifikasi', $history->status_sebelumnya);
        $this->assertSame('diproses', $history->status_baru);
        $this->assertEquals($this->fixture['staff']->id, $history->diubah_oleh);
        $this->assertNotEmpty($history->created_at);
        $this->assertState($id, 'diproses', 2);
        $this->assertDatabaseHas('notifikasi', ['riwayat_status_id' => $history->id]);
    }
}
