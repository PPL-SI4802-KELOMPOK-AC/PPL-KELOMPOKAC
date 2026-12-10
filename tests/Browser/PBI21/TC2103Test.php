<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2103Test extends PBI21TestCase
{
    public function test_draf_dapat_memilih_pengajuan_dari_wilayah_yang_sama(): void
    {
        $submission = $this->submissionForRegion($this->regionA, 'PBI21-UJI-LOKAL');
        $this->browse(function (Browser $browser) use ($submission) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->click('[data-detail-new]')->pause($this->stepPauseMs())->waitFor('[data-editor]')
                ->waitFor("option[value=\"$submission\"]")->pause($this->stepPauseMs())
                ->select('pengajuan_id', (string) $submission)->pause($this->stepPauseMs())
                ->select('tahap', 'Survei')->pause($this->stepPauseMs())
                ->typeSlowly('tanggal_progres', '2026-12-02', 120)->pause($this->stepPauseMs())
                ->typeSlowly('capaian_kk', '0', 120)->pause($this->stepPauseMs())
                ->typeSlowly('keterangan', $this->testNote('Uji relasi pengajuan'), 80)->pause($this->stepPauseMs())
                ->press('Simpan draf')->waitForText('Draf progres disimpan.');
            $this->trackMarkedProgress();
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['wilayah_id' => $this->regionA, 'pengajuan_id' => $submission, 'status' => 'draft']);
    }
}
