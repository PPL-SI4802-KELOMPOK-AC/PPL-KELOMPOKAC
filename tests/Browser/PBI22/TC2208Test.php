<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2208Test extends PBI22TestCase
{
    public function test_petugas_memperbarui_cakupan_dan_periode_draf_miliknya(): void
    {
        $draft = $this->seedDraft(['kabupaten' => null]);
        $newDistrict = $this->fixtureRegion(forWrite: false)['district'];
        $this->fixtureRegion($newDistrict, forWrite: false);
        $codes = array_column(app(\App\Services\Pengajuan\LocationCatalog::class)->villages($newDistrict), 'code');
        $expected = DB::table('wilayah')->whereIn('kode_referensi', $codes)->count();
        $updated = $this->validFilters(['judul' => $draft->judul, 'kabupaten' => $newDistrict, 'periode_awal' => '2026-06-01', 'periode_akhir' => '2026-12-31']);
        $this->browse(function (Browser $browser) use ($draft, $updated, $expected) {
            $this->signIn($browser, path: '/pemerintah/laporan/'.$draft->id);
            $browser->assertSee('Semua kabupaten/kota')->assertSee('Status pengajuan: Semua status');
            $this->assertGreaterThan($expected, $this->reportNumber($browser, 'count', 'wilayah'));
            $browser->clickLink('Edit draf')->waitFor('#kabupaten', 30);
            $browser->select('kabupaten', $updated['kabupaten']);
            $browser->script('document.querySelector("[name=periode_awal]").value="'.$updated['periode_awal'].'"; document.querySelector("[name=periode_akhir]").value="'.$updated['periode_akhir'].'";');
            $browser->press('Tampilkan pratinjau')->pause($this->stepPauseMs())->waitForText('Simpan perubahan', 30);
            $this->assertSame($expected, $this->reportNumber($browser, 'count', 'wilayah'));
            $this->assertSame($expected, $this->reportNumber($browser, 'total', 'wilayah'));
            $browser->press('Simpan perubahan')->pause($this->stepPauseMs())->waitForText('Draf laporan berhasil diperbarui.', 30);
            $this->assertSame($expected, $this->reportNumber($browser, 'total', 'wilayah'));
        });
        $saved = DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first();
        $this->assertSame($newDistrict, (string) $saved->kabupaten);
        $this->assertSame('2026-06-01', substr((string) $saved->periode_awal, 0, 10));
        $this->assertSame((int) $this->owner->id, (int) $saved->user_id);
    }
}
