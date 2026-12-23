<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Tests\Support\ReviewBrowser;

final class TC1505Test extends PBI15TestCase
{
    /** TC-15-05 · Terapkan transisi sah */
    public function test_tc_15_05_terapkan_transisi_sah(): void
    {
        $staff = $this->fixture['staff'];
        $owner = $this->fixture['society'];
        $id = $this->submission(self::CONTINUE);
        $this->transitionEvent($id);
        $ticket = $this->ticketNumber();
        $history = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id);
        $initialCount = $history->count();
        $note = 'Survei dijadwalkan';

        $this->browse(function (ReviewBrowser $browser) use ($id, $ticket, $note, $staff, $owner, $history, $initialCount) {
            $browser->loginAs($staff)->visit('/pemerintah/tindak-lanjut/'.$id)->waitFor('@form-tindak-lanjut')
                ->assertSee($ticket)->assertSelected('tindakan', 'diproses')
                ->type('alasan', $note)->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->assertSeeIn('@ringkasan-draf', 'Diverifikasi → Diproses')
                ->assertSeeIn('@ringkasan-draf', $note)->assertSeeIn('@status-pengajuan', 'Diverifikasi');

            $draft = DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $id)->sole();
            $this->assertNull($draft->diterapkan_pada);
            $this->assertSame($initialCount, $history->count());
            $this->assertDatabaseMissing('notifikasi', ['pengajuan_id' => $id]);
            $browser->explain("TiDB menyimpan draf {$draft->id}. Status tiket {$id} tetap Diverifikasi dan riwayat belum bertambah.", 5000);

            $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForTextIn('@status-pengajuan', 'Diproses')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diverifikasi → Diproses');

            $applied = DB::table('tindak_lanjut_pengajuan')->find($draft->id);
            $this->assertNotNull($applied->diterapkan_pada);
            $this->assertEquals($staff->id, $applied->diterapkan_oleh_id);
            $entry = (clone $history)->where('id', $applied->riwayat_status_id)->sole();
            $this->assertSame('diverifikasi', $entry->status_sebelumnya);
            $this->assertSame('diproses', $entry->status_baru);
            $this->assertEquals($staff->id, $entry->diubah_oleh);
            $this->assertNotEmpty($entry->created_at);
            $this->assertSame($initialCount + 1, $history->count());
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $id, 'status_terkini' => 'diproses']);
            $notification = DB::table('notifikasi')->where('pengajuan_id', $id)->sole();
            $this->assertEquals($entry->id, $notification->riwayat_status_id);
            $this->assertEquals($owner->id, $notification->user_id);
            $browser->explain("TiDB mencatat status Diproses, riwayat {$entry->id}, dan notifikasi {$notification->id}.", 5000);

            $browser->loginAs($owner)->visit('/pengajuan/riwayat/'.$id)->assertSee($ticket)->assertSee('Dalam Proses');
            $browser->explain("Warga melihat status Dalam Proses. Hasil tiket {$id} tetap tersimpan di TiDB.", 5000);
        });
    }
}
