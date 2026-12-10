<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_01_melihat_dashboard_dan_menggunakan_filter(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update([
            'kode_referensi' => '32.78.01.1004',
            'kondisi_listrik' => 'akses_terbatas',
        ]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->assertPathIs('/pemerintah/dashboard')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3')
                ->select('kabupaten', '3278')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled')
                ->select('kecamatan', '32.78.01')->select('desa', '32.78.01.1004')
                ->select('year', '2026')->select('kondisi', 'akses_terbatas')->pressForNavigation('Terapkan');

            $this->ready($browser);
            $browser->assertQueryStringHas('desa', '32.78.01.1004')
                ->assertSeeIn('[data-gov-period]', 'Tahun 2026')
                ->assertSeeIn('[data-gov-applied-summary]', 'Akses listrik terbatas')
                ->assertSeeIn('[data-gov-metric="submitted"]', '2')
                ->pressForNavigation('Reset');

            $this->ready($browser);
            $browser->assertQueryStringMissing('desa')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3');
        });
    }
}
