<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2106Test extends PBI21TestCase
{
    public function test_draf_boleh_disimpan_dengan_data_progres_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->click('[data-detail-new]')->pause($this->stepPauseMs())->waitFor('[data-editor]')
                ->typeSlowly('keterangan', $this->testNote(''), 80)->pause($this->stepPauseMs())->press('Simpan draf')
                ->waitForText('Draf progres disimpan.')->waitForText('Tahap belum diisi')
                ->assertSee('Tanggal belum diisi')->assertSee('Capaian KK belum diisi');
            $this->trackMarkedProgress();
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['wilayah_id' => $this->regionA, 'status' => 'draft', 'tahap_progres' => null, 'tanggal_progres' => null, 'capaian_kk' => null]);
    }
}
