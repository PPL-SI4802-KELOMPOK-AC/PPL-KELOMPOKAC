<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1807Test extends PBI18TestCase
{
    /** TC-18-07 · Kejadian ulang setelah notifikasi dihapus */
    public function test_tc_18_07_replay_after_delete_keeps_notification_hidden(): void
    {
        $event = $this->transitionEvent($this->submission());
        event($event);
        $this->browse(function (Browser $browser) use ($event) {
            $this->inbox($browser)->clickLink($this->ticketNumber().' · Diverifikasi')->press('Hapus')->acceptDialog()
                ->waitForText('Kotak masuk kosong.');
            $this->assertSame(0, Artisan::call('notifikasi-status:retry', ['riwayat' => $event->historyId]));
            $browser->refresh()->assertSee('Kotak masuk kosong.')->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca');
        });
        $this->assertSame(1, DB::table('notifikasi')->where('riwayat_status_id', $event->historyId)->whereNotNull('dihapus_pada')->count());
    }
}
