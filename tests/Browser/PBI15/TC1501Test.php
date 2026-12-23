<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1501Test extends PBI15TestCase
{
    /** TC-15-01 · Buat draf tindak lanjut */
    public function test_tc_15_01_buat_draf_tindak_lanjut(): void
    {
        $id = $this->submission(self::CONTINUE, status: 'diverifikasi');

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->select('tindakan', 'diproses')->type('alasan', 'Survei dijadwalkan')
                ->press('Simpan draf')->waitFor('@ringkasan-draf')
                ->refresh()->assertSeeIn('@ringkasan-draf', 'Survei dijadwalkan')
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertMissing('@entri-tindak-lanjut');
        });

        $this->assertDatabaseHas('tindak_lanjut_pengajuan', [
            'pengajuan_id' => $id, 'status_asal' => 'diverifikasi', 'status_tujuan' => 'diproses',
            'catatan' => 'Survei dijadwalkan', 'aktif' => true, 'diterapkan_pada' => null,
        ]);
        $this->assertState($id, 'diverifikasi', 0);
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
