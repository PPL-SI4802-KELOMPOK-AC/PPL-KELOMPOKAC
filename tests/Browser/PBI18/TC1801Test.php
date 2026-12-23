<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1801Test extends PBI18TestCase
{
    /** TC-18-01 · Buat notifikasi dari perubahan status sah */
    public function test_tc_18_01_valid_change_creates_notification(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->saveAndApply($browser)->waitForText('Tindak lanjut berhasil disimpan.');
            $browser->loginAs($this->fixture['society'])->visit('/pengajuan/riwayat')
                ->clickLink('Kotak Masuk')->assertSeeIn('@jumlah-belum-dibaca', '1 belum dibaca')
                ->assertSeeLink($this->ticketNumber().' · Diverifikasi')->assertSee('Belum dibaca');
        });
        $this->assertState($id, 'diverifikasi', 1);
        $historyId = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->value('id');
        $this->assertSame(1, DB::table('notifikasi')->where('user_id', $this->fixture['society']->id)
            ->where('riwayat_status_id', $historyId)->whereNull('dibaca_pada')->count());
    }
}
