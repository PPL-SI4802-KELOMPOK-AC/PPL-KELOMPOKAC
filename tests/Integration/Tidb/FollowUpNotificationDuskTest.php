<?php

namespace Tests\Integration\Tidb;

use Illuminate\Support\Facades\DB;
use Tests\Support\ReviewBrowser;
use Tests\Support\TidbTeamDuskTestCase;

final class FollowUpNotificationDuskTest extends TidbTeamDuskTestCase
{
    public function test_tindak_lanjut_dan_notifikasi_tersimpan_di_tidb(): void
    {
        [$staff, $owner, $credentials] = $this->teamAccounts();
        [$id, $ticket] = $this->createAssignedTicket($staff, $owner, 'PBI18');

        $this->browse(function (ReviewBrowser $browser) use ($id, $owner, $ticket, $credentials) {
            $path = '/pemerintah/tindak-lanjut/'.$id;
            $this->signIn($browser, $credentials['petugas']);
            $browser->visit($path)->waitFor('@form-tindak-lanjut')->assertSee($ticket)->assertSelected('tindakan', 'diverifikasi')
                ->type('alasan', 'Bukti demo penyimpanan ke TiDB')->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->assertSeeIn('@status-pengajuan', 'Diajukan');

            $draft = DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $id)->sole();
            $this->assertNull($draft->diterapkan_pada);
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $id, 'status_terkini' => 'diajukan']);
            $this->assertDatabaseMissing('riwayat_status_pengajuan', ['pengajuan_id' => $id]);
            $this->assertDatabaseMissing('notifikasi', ['pengajuan_id' => $id]);
            $browser->explain("TiDB mencatat ID draf {$draft->id}. Status pengajuan tetap Diajukan.", 5000);

            $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForTextIn('@status-pengajuan', 'Diverifikasi');

            $history = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->sole();
            $notification = DB::table('notifikasi')->where('pengajuan_id', $id)->sole();
            $this->assertSame('tindak_lanjut', $history->jenis_tindakan);
            $this->assertSame('diajukan', $history->status_sebelumnya);
            $this->assertSame('diverifikasi', $history->status_baru);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', ['id' => $draft->id, 'riwayat_status_id' => $history->id]);
            $this->assertEquals($history->id, $notification->riwayat_status_id);
            $this->assertEquals($owner->id, $notification->user_id);
            $browser->explain("TiDB mencatat status Diverifikasi, ID riwayat {$history->id} dan ID notifikasi {$notification->id}.", 5000);

            $browser->press('Keluar')->waitForLocation('/login');
            $this->signIn($browser, $credentials['warga-a']);
            $browser->visit('/notifikasi')->waitForLink($ticket.' · Diverifikasi')
                ->clickLink($ticket.' · Diverifikasi')->waitForText('Detail Notifikasi')
                ->assertSeeIn('@status-baca', 'Belum dibaca')->press('Tandai Dibaca')
                ->waitForTextIn('@status-baca', 'Sudah dibaca');
            $this->assertNotNull(DB::table('notifikasi')->where('id', $notification->id)->value('dibaca_pada'));
            $browser->explain("Kolom dibaca_pada terisi untuk notifikasi {$notification->id}. Data uji tetap tersedia di TiDB.", 5000);
        });
    }
}
