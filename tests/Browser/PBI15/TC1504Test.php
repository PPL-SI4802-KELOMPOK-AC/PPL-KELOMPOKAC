<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1504Test extends PBI15TestCase
{
    /** TC-15-04 · Hapus draf tindak lanjut dengan konfirmasi */
    public function test_tc_15_04_hapus_draf_tindak_lanjut_dengan_konfirmasi(): void
    {
        $id = $this->submission(self::CONTINUE);
        $event = $this->transitionEvent($id);
        event($event);
        $notification = (array) DB::table('notifikasi')->where('pengajuan_id', $id)->sole();
        $history = (array) DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->sole();
        $note = 'Survei dijadwalkan';

        $this->browse(function (Browser $browser) use ($id, $note, $history, $notification) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', $note)->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->assertSeeIn('@ringkasan-draf', $note);
            $draft = (array) DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $id)->sole();

            $browser->press('Hapus draf')->waitForDialog()
                ->assertDialogOpened('Hapus draf tindak lanjut ini?')->dismissDialog()
                ->refresh()->assertSeeIn('@ringkasan-draf', $note)
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi');
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);
            $this->assertState($id, 'diverifikasi', 1);

            $browser->press('Hapus draf')->waitForDialog()->acceptDialog()
                ->waitForText('Draf dihapus.')->refresh()
                ->assertMissing('@ringkasan-draf')->assertPresent('@form-tindak-lanjut')
                ->assertSelected('tindakan', 'diproses')->assertSee('Simpan draf')
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diajukan → Diverifikasi');
            $this->assertDatabaseMissing('tindak_lanjut_pengajuan', ['id' => $draft['id']]);
            $this->assertDatabaseMissing('tindak_lanjut_pengajuan', ['pengajuan_id' => $id]);
            $this->assertState($id, 'diverifikasi', 1);
            $this->assertDatabaseHas('riwayat_status_pengajuan', $history);
            $this->assertSame(1, DB::table('notifikasi')->where('pengajuan_id', $id)->count());
            $this->assertDatabaseHas('notifikasi', $notification);

            $browser->loginAs($this->fixture['society'])->visit('/notifikasi')
                ->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi');
        });
    }
}
