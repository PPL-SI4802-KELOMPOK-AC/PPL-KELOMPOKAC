<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1806Test extends PBI18TestCase
{
    /** TC-18-06 · Deduplikasi saat kejadian diproses ulang */
    public function test_tc_18_06_replayed_event_creates_one_notification(): void
    {
        $event = $this->transitionEvent($this->submission());
        event($event);
        event($event);
        $this->browse(function (Browser $browser) {
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-notifikasi"]\').length', 1);
        });
        $this->assertSame(1, DB::table('notifikasi')->where('riwayat_status_id', $event->historyId)->count());
    }
}
