<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1803Test extends PBI18TestCase
{
    /** TC-18-03 · Tandai sudah dibaca */
    public function test_tc_18_03_read_persists_and_updates_count(): void
    {
        $first = $this->transitionEvent($this->submission());
        event($first);
        event($this->transitionEvent($this->submission()));
        $id = $this->notificationId($first->historyId);
        $this->browse(function (Browser $browser) use ($id) {
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '2 belum dibaca')
                ->clickLink($this->ticketNumber().' · Diverifikasi')->press('Tandai Dibaca')->refresh()
                ->assertSeeIn('@status-baca', 'Sudah dibaca')->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca');
            $readAt = DB::table('notifikasi')->where('id', $id)->value('dibaca_pada');
            $this->assertNotNull($readAt);
            // Pastikan kemungkinan penulisan ulang dapat dibedakan hingga satuan detik.
            $browser->pause(1100);
            $this->requestNotification($browser, 'notifikasi.read', $id, 'PATCH', 200);
            $this->assertSame($readAt, DB::table('notifikasi')->where('id', $id)->value('dibaca_pada'));
            $browser->clickLink('Kembali ke Kotak Masuk')->clickLink($this->ticketNumber(2).' · Diverifikasi')
                ->assertSeeIn('@status-baca', 'Belum dibaca');
        });
    }
}
