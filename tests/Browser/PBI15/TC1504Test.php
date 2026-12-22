<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1504Test extends PBI15TestCase
{
    /** TC-15-04 · Hapus notifikasi dengan konfirmasi */
    public function test_tc_15_04_hapus_notifikasi_dengan_konfirmasi(): void
    {
        $id = $this->submission(self::CONTINUE);
        $event = $this->transitionEvent($id);
        event($event);
        $notificationId = DB::table('notifikasi')->where('riwayat_status_id', $event->historyId)->value('id');

        $this->browse(function (Browser $browser) use ($id, $notificationId) {
            $browser->loginAs($this->fixture['society'])->visit('/notifikasi')
                ->clickLink('PLTS-UJI-1 · Diverifikasi')->press('Hapus')
                ->waitForDialog()->dismissDialog()
                ->clickLink('Kembali ke Kotak Masuk')->assertSeeLink('PLTS-UJI-1 · Diverifikasi')
                ->clickLink('PLTS-UJI-1 · Diverifikasi')->press('Hapus')->waitForDialog()->acceptDialog()
                ->waitForText('Notifikasi dihapus.')->assertSee('Kotak masuk kosong.')
                ->visit('/notifikasi/'.$notificationId)->assertSee('404')
                ->visit('/pengajuan/riwayat/'.$id)->assertSee('Diverifikasi');

            // Kolom hasil yang diharapkan pada baris Jira ini juga meminta verifikasi hapus draf.
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->press('Hapus draf')->waitForDialog()->dismissDialog()
                ->clickLink('Kembali ke daftar tindak lanjut')->waitForLink('PLTS-UJI-1')
                ->refresh()->assertSee('Draf tersimpan')->clickLink('PLTS-UJI-1')
                ->waitFor('@ringkasan-draf')->press('Hapus draf')->waitForDialog()->acceptDialog()
                ->waitForText('Draf dihapus.')->refresh()->assertMissing('@ringkasan-draf')
                ->clickLink('Kembali ke daftar tindak lanjut')->waitForLink('PLTS-UJI-1')
                ->assertDontSee('Draf tersimpan');
        });

        $this->assertDatabaseCount('tindak_lanjut_pengajuan', 0);
        $this->assertState($id, 'diverifikasi', 1);
        $this->assertDatabaseHas('riwayat_status_pengajuan', ['id' => $event->historyId]);
        $this->assertNotNull(DB::table('notifikasi')->where('id', $notificationId)->value('dihapus_pada'));
    }
}
