<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1503Test extends PBI15TestCase
{
    /** TC-15-03 · Ubah draf tindak lanjut */
    public function test_tc_15_03_ubah_draf_tindak_lanjut(): void
    {
        $id = $this->submission(self::CONTINUE, status: 'diverifikasi');
        $note = 'Survei dijadwalkan ulang';

        $this->browse(function (Browser $browser) use ($id, $note) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', 'Jadwal awal')->press('Simpan draf')->waitForLink('Ubah draf');
            $draft = $this->runRows('tindak_lanjut_pengajuan')->sole();
            $browser->clickLink('Ubah draf')->waitFor('#alasan')
                ->type('alasan', $note)->assertInputValue('alasan', $note)
                ->press('Simpan perubahan')->waitForText($note)
                ->refresh()->assertSeeIn('@ringkasan-draf', $note)
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->loginAs($this->fixture['society'])->visit('/notifikasi')->assertSee('Kotak masuk kosong.');

            $this->assertDatabaseHas('tindak_lanjut_pengajuan', [
                'id' => $draft->id, 'catatan' => $note, 'versi' => 2, 'diterapkan_pada' => null,
            ]);
        });

        $this->assertSame(1, $this->runRows('tindak_lanjut_pengajuan')->count());
        $this->assertState($id, 'diverifikasi', 0);
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
