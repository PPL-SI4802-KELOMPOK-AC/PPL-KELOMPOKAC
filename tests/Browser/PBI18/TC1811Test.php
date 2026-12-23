<?php

namespace Tests\Browser\PBI18;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use RuntimeException;

final class TC1811Test extends PBI18TestCase
{
    /** TC-18-11 · Pulih setelah pemrosesan sementara gagal */
    public function test_tc_18_11_retry_recovers_notification_after_failure(): void
    {
        $id = $this->submission();
        $event = $this->transitionEvent($id);
        $fail = true;
        $failedInsert = false;
        DB::connection()->beforeExecuting(function ($sql, $bindings, $connection) use (&$fail, &$failedInsert) {
            if ($fail && preg_match('/^insert(?: ignore)? into .notifikasi./i', $sql)) {
                $failedInsert = true;
                throw new QueryException($connection->getName(), $sql, $bindings, new RuntimeException('uji retry'));
            }
        });
        try {
            event($event);
        } finally {
            $fail = false;
        }
        $this->assertTrue($failedInsert, 'Percobaan insert notifikasi pertama harus gagal.');
        $this->assertState($id, 'diverifikasi', 1);
        $this->assertSame(0, $this->runRows('notifikasi')->count());
        $this->assertSame(0, Artisan::call('notifikasi-status:retry', ['riwayat' => $event->historyId]));
        $this->assertSame(0, Artisan::call('notifikasi-status:retry', ['riwayat' => $event->historyId]));
        $this->assertSame(1, $this->runRows('notifikasi')->count());
        $this->browse(function (Browser $browser) {
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi');
        });
    }
}
