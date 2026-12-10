<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2114Test extends PBI21TestCase
{
    public function test_petugas_membuat_dan_memfinalkan_koreksi(): void
    {
        $original = $this->finalRecord(['catatan_progres' => 'Catatan final lama', 'capaian_kk' => 5]);
        $this->browse(function (Browser $browser) use ($original) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->click('[data-action="correct"][data-id="'.$original.'"]')->pause($this->stepPauseMs())->waitFor('[data-editor]')
                ->select('tahap', 'Pemasangan')->pause($this->stepPauseMs())
                ->typeSlowly('tanggal_progres', '2026-12-02', 120)->pause($this->stepPauseMs())
                ->typeSlowly('capaian_kk', '4', 120)->pause($this->stepPauseMs())
                ->typeSlowly('alasan_koreksi', $this->testNote('Perbaikan hasil pencatatan'), 80)->pause($this->stepPauseMs())
                ->press('Simpan draf')->waitForText('Draf koreksi disimpan. Finalkan setelah diperiksa.')
                ->waitForText('Perbaikan hasil pencatatan', 20);
            $correctionId = (int) DB::table('progres_elektrifikasi')->where('dikoreksi_dari_id', $original)->value('id');
            $this->assertGreaterThan(0, $correctionId);
            $browser->script('window.confirm=()=>true');
            $browser->click('[data-action="finalize"][data-id="'.$correctionId.'"]')
                ->waitForText('Catatan progres difinalkan.');
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $original, 'status' => 'final']);
        $correction = DB::table('progres_elektrifikasi')->where('dikoreksi_dari_id', $original)->first();
        $this->assertNotNull($correction);
        $this->assertSame('final', $correction->status);
        $this->assertSame($this->testNote('Perbaikan hasil pencatatan'), $correction->alasan_koreksi);
    }
}
