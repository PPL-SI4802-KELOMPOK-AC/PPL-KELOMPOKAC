<?php

namespace Tests\Browser\PBI22;

use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2207Test extends PBI22TestCase
{
    public function test_cakupan_tanpa_data_ditampilkan_dengan_nol(): void
    {
        $district = null;
        foreach (app(LocationCatalog::class)->districts() as $code => $name) {
            $prefix = substr((string) $code, 0, 2).'.'.substr((string) $code, 2, 2).'.%';
            if (! DB::table('wilayah')->where('kode_referensi', 'like', $prefix)->exists()) {
                $district = (string) $code;
                break;
            }
        }
        if ($district === null) $this->markTestSkipped('Semua kabupaten/kota pada katalog memiliki data wilayah; tidak ada cakupan kosong untuk diuji.');

        $filters = $this->validFilters(['kabupaten' => $district]);
        $this->browse(function (Browser $browser) use ($filters) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $this->assertSame('0', $browser->text('[data-report-count="wilayah"]'));
            $this->assertSame('0', $browser->text('[data-report-count="pengajuan"]'));
            $this->assertSame('0', $browser->text('[data-report-count="plts-selesai"]'));
        });
    }
}
