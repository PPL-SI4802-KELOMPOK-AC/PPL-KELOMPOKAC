<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1811Test extends PBI18TestCase
{
    /** TC-18-11 · Pulih setelah pemrosesan sementara gagal */
    public function test_tc_18_11_retry_recovers_notification_after_failure(): void
    {
        $id = $this->submission();
        $event = $this->transitionEvent($id);
        DB::unprepared("CREATE TRIGGER fail_notification BEFORE INSERT ON notifikasi BEGIN SELECT RAISE(ABORT, 'uji retry'); END");
        event($event);
        $this->assertState($id, 'diverifikasi', 1);
        $this->assertSame(0, DB::table('notifikasi')->count());
        DB::unprepared('DROP TRIGGER fail_notification');
        $this->assertSame(0, Artisan::call('notifikasi-status:retry', ['riwayat' => $event->historyId]));
        $this->assertSame(0, Artisan::call('notifikasi-status:retry', ['riwayat' => $event->historyId]));
        $this->assertSame(1, DB::table('notifikasi')->count());
        $this->browse(function (Browser $browser) {
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink('PLTS-UJI-1 · Diverifikasi');
        });
    }
}
