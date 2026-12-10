<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2102Test extends PBI21TestCase
{
    public function test_menyimpan_draf_tanpa_pengajuan(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->click('[data-detail-new]')->pause($this->stepPauseMs())->waitFor('[data-editor]')
                ->select('tahap', 'Survei')->pause($this->stepPauseMs())
                ->typeSlowly('tanggal_progres', '2026-12-02', 120)->pause($this->stepPauseMs())
                ->typeSlowly('capaian_kk', '0', 120)->pause($this->stepPauseMs())
                ->typeSlowly('keterangan', $this->testNote('Uji PBI-21 tanpa pengajuan'), 80)->pause($this->stepPauseMs())
                ->press('Simpan draf')->waitForText('Draf progres disimpan.')
                ->waitForText('Uji PBI-21 tanpa pengajuan', 20);
            $this->trackMarkedProgress();
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['wilayah_id' => $this->regionA, 'status' => 'draft', 'pengajuan_id' => null]);
    }
}
