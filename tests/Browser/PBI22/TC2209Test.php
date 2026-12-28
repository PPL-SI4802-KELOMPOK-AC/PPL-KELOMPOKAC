<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2209Test extends PBI22TestCase
{
    public function test_petugas_menghapus_draf_miliknya_tanpa_mengubah_data_sumber(): void
    {
        $draft = $this->seedDraft();
        $sourceBefore = $this->sourceCounts();
        $this->browse(function (Browser $browser) use ($draft) {
            $this->signIn($browser, path: '/pemerintah/laporan/'.$draft->id);
            $browser->press('Hapus draf')->pause($this->stepPauseMs())->acceptDialog()->pause($this->stepPauseMs())
                ->waitForText('Draf laporan saya', 30)->assertSee('Draf laporan berhasil dihapus.');
        });
        $this->assertDatabaseMissing('laporan_elektrifikasi', ['id' => $draft->id]);
        $this->assertSame($sourceBefore, $this->sourceCounts(), 'Penghapusan draf tidak boleh mengubah data sumber.');
    }

    private function sourceCounts(): array
    {
        return [
            'wilayah' => DB::table('wilayah')->count(),
            'pengajuan' => DB::table('pengajuan_plts')->count(),
            'progres' => DB::table('progres_elektrifikasi')->count(),
        ];
    }
}
