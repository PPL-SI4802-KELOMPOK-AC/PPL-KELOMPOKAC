<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2105Test extends PBI21TestCase
{
    public function test_petugas_mengubah_draf_miliknya(): void
    {
        $id = $this->draft(['tahap_progres' => 'Survei', 'tanggal_progres' => '2026-12-01', 'capaian_kk' => 0]);
        $this->browse(function (Browser $browser) use ($id) {
            $this->openProgressEditor($browser, 'edit', $id)
                ->select('tahap', 'Pemasangan')->pause($this->stepPauseMs())
                ->typeSlowly('capaian_kk', '5', 120)->pause($this->stepPauseMs())
                ->typeSlowly('keterangan', $this->testNote('Draf diperbarui'), 100)->pause($this->stepPauseMs())
                ->click('[data-save-draft]')
                ->waitForTextIn('[data-toast]', 'Draf progres diperbarui.', 30)
                ->waitForTextIn('.progress-timeline', 'Draf diperbarui', 30);
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $id, 'status' => 'draft', 'tahap_progres' => 'Pemasangan', 'capaian_kk' => 5]);
    }
}
