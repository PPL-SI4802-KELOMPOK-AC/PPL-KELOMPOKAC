<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1813Test extends PBI18TestCase
{
    private int $legacyNotification;

    protected function beforeNotificationMigration(array $fixture): void
    {
        $ownerId = $fixture['society']->id;
        $submissionId = DB::table('pengajuan_plts')->insertGetId([
            'user_id' => $ownerId,
            'nomor_tiket' => 'PLTS-LAMA',
            'status_terkini' => 'diajukan',
            'status_diperbarui_pada' => now(),
        ]);
        $this->legacyNotification = DB::table('notifikasi')->insertGetId([
            'user_id' => $ownerId,
            'pengajuan_id' => $submissionId,
            'jenis' => 'pemberitahuan',
            'pesan' => 'Pesan lama untuk pengusul.',
        ]);
        DB::table('notifikasi')->insert([
            'user_id' => $ownerId,
            'pengajuan_id' => $submissionId,
            'jenis' => 'pemberitahuan',
            'pesan' => 'Pesan lama kedua.',
            'dibaca_pada' => '2026-12-01 08:00:00',
        ]);
    }

    public function test_tc_18_13_legacy_notification_is_accessible_after_migration(): void
    {
        $this->assertSame(2, DB::table('notifikasi')->whereNull('riwayat_status_id')->count());
        $this->browse(function (Browser $browser) {
            $this->inbox($browser, 'other')->visit('/notifikasi/'.$this->legacyNotification)
                ->assertSee('404')->assertDontSee('Pesan lama untuk pengusul.');
            $this->inbox($browser)->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink('PLTS-LAMA · Pemberitahuan')->visit('/notifikasi/'.$this->legacyNotification)
                ->assertSee('Detail Notifikasi')->assertSee('Pesan lama untuk pengusul.')
                ->press('Tandai Dibaca')->refresh()->assertSeeIn('@status-baca', 'Sudah dibaca')
                ->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca');
        });
    }
}
