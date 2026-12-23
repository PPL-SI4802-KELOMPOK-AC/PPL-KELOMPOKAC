<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1804Test extends PBI18TestCase
{
    /** TC-18-04 · Hapus notifikasi dengan konfirmasi */
    public function test_tc_18_04_cancel_and_confirm_delete(): void
    {
        $id = $this->submission();
        $event = $this->transitionEvent($id);
        event($event);
        $notificationId = $this->notificationId($event->historyId);
        $this->browse(function (Browser $browser) use ($id, $notificationId) {
            $this->inbox($browser)->clickLink($this->ticketNumber().' · Diverifikasi')
                ->press('Hapus')->assertDialogOpened('Hapus notifikasi ini?')->dismissDialog()
                ->clickLink('Kembali ke Kotak Masuk')->assertSeeLink($this->ticketNumber().' · Diverifikasi')
                ->clickLink($this->ticketNumber().' · Diverifikasi')->press('Hapus')->acceptDialog()
                ->waitForText('Notifikasi dihapus.')->assertSee('Kotak masuk kosong.')
                ->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca')
                ->visit('/notifikasi/'.$notificationId)->assertSee('404')
                ->visit('/pengajuan/riwayat/'.$id)->assertSee('Diverifikasi');
        });
        $this->assertState($id, 'diverifikasi', 1);
        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id' => $event->historyId, 'pengajuan_id' => $id, 'status_baru' => 'diverifikasi',
        ]);
        $this->assertNotNull(DB::table('notifikasi')->where('id', $notificationId)->value('dihapus_pada'));
    }
}
