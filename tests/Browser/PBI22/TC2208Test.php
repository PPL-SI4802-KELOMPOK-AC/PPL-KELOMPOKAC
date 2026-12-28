<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2208Test extends PBI22TestCase
{
    public function test_petugas_memperbarui_cakupan_dan_periode_draf_miliknya(): void
    {
        $draft = $this->seedDraft();
        $districts = app(\App\Services\Pengajuan\LocationCatalog::class)->districts();
        $newDistrict = (string) array_key_last($districts);
        $updated = $this->validFilters(['judul' => $draft->judul, 'kabupaten' => $newDistrict, 'periode_awal' => '2026-06-01', 'periode_akhir' => '2026-12-31']);
        $this->browse(function (Browser $browser) use ($draft, $updated) {
            $this->signIn($browser, path: '/pemerintah/laporan/'.$draft->id.'/edit');
            $browser->select('kabupaten', $updated['kabupaten']);
            $browser->script('document.querySelector("[name=periode_awal]").value="'.$updated['periode_awal'].'"; document.querySelector("[name=periode_akhir]").value="'.$updated['periode_akhir'].'";');
            $browser->press('Tampilkan pratinjau')->pause($this->stepPauseMs())->waitForText('Simpan perubahan', 30)
                ->press('Simpan perubahan')->pause($this->stepPauseMs())->waitForText('Draf laporan berhasil diperbarui.', 30);
        });
        $saved = DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first();
        $this->assertSame($newDistrict, (string) $saved->kabupaten);
        $this->assertSame('2026-06-01', substr((string) $saved->periode_awal, 0, 10));
        $this->assertSame((int) $this->owner->id, (int) $saved->user_id);
    }
}
