<?php

namespace Tests\Browser\PBI22;

use App\Services\ProgresElektrifikasi\LaporanProgresElektrifikasi;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2204Test extends PBI22TestCase
{
    public function test_draf_progres_diabaikan_dalam_laporan(): void
    {
        $fixture = $this->seedDraftProgressFixture();
        $filters = $this->validFilters(['kabupaten' => $fixture['region']['district']]);
        $effective = app(LaporanProgresElektrifikasi::class)->terbaruPerWilayahSampai($filters['periode_akhir']);
        $this->assertFalse($effective->contains(fn ($row) => (int) $row->id === $fixture['id']), 'Progres draft tidak boleh masuk daftar progres final efektif.');
        $regionIds = DB::table('wilayah')->where('kode_referensi', 'like', substr($fixture['region']['district'], 0, 2).'.'.substr($fixture['region']['district'], 2, 2).'.%')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $expectedKk = $effective->whereIn('wilayah_id', $regionIds)->sum(fn ($row) => (int) ($row->capaian_kk ?? 0));

        $this->browse(function (Browser $browser) use ($filters, $expectedKk) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $this->assertSame((int) $expectedKk, (int) str_replace('.', '', $browser->text('[data-report-total="kk-terlayani"]')));
        });
    }
}
