<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

trait TC1902MenggunakanFilterDashboard
{
    public function test_tc_pbi1902_menggunakan_filter_dashboard(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update([
            'kode_referensi' => '32.78.01.1004', 'kondisi_listrik' => 'akses_terbatas',
        ]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $defaultSummary = 'Semua periode • Semua kabupaten/kota • Semua kecamatan • Semua desa/kelurahan • Semua kondisi listrik';
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.pbi19DashboardRequests = 0;
                window.fetch = (url, options) => {
                    if (new URL(url, location.origin).pathname !== '/pemerintah/dashboard/data') return originalFetch(url, options);
                    window.pbi19DashboardRequests++;
                    return new Promise(resolve => { window.pbi19ResumeDashboard = resolve; }).then(() => originalFetch(url, options));
                };
                JS);
            $browser->assertSeeIn('.gov-filter-panel', 'Filter Dashboard')
                ->assertScript('getComputedStyle(document.querySelector(".gov-filter-fields")).gridTemplateColumns.split(" ").length', 5)
                ->assertDisabled('#dashboard-subdistrict')->assertDisabled('#dashboard-village')
                ->select('kabupaten', '3278')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $browser->select('kecamatan', '32.78.01')->select('desa', '32.78.01.1004')
                ->select('year', '2026')->select('kondisi', 'akses_terbatas')
                ->assertVisible('[data-gov-draft-status][data-pending]')->assertQueryStringMissing('kabupaten')
                ->assertSeeIn('[data-gov-applied-summary]', $defaultSummary)
                ->assertSeeIn('[data-gov-area]', 'Jawa Barat')->assertSeeIn('[data-gov-period]', 'Semua periode')
                ->assertSeeIn('[data-gov-chart-total]', '3')->assertCount('[data-gov-village] option', 3)
                ->assertScript('window.pbi19DashboardRequests', 0);

            $browser->press('Terapkan')->waitUntil('typeof window.pbi19ResumeDashboard === "function"')
                ->assertVisible('.gov-loading-spinner')->assertAttribute('[data-gov-results]', 'aria-busy', 'true')
                ->assertSeeIn('[data-gov-area]', 'Kota Tasikmalaya › Kecamatan Cihideung › Argasari')
                ->assertSeeIn('[data-gov-period]', 'Tahun 2026')->assertSeeIn('[data-gov-chart-total]', '—')
                ->assertCount('[data-gov-village] option', 1);
            $browser->script('window.pbi19ResumeDashboard();');
            $this->ready($browser);
            $browser->assertQueryStringHas('desa', '32.78.01.1004')->assertQueryStringHas('year', '2026')
                ->assertSeeIn('[data-gov-applied-summary]', 'Tahun 2026 • Kota Tasikmalaya • Kecamatan Cihideung • Argasari • Akses listrik terbatas')
                ->assertSeeIn('[data-gov-map-scope]', 'Argasari')->assertMissing('[data-gov-draft-status][data-pending]')
                ->assertSeeIn('[data-gov-metric="submitted"]', '2')->assertSeeIn('[data-gov-metric="mapped"]', '1')
                ->assertSeeIn('[data-gov-chart-total]', '2')->assertSeeIn('[data-gov-follow="waiting"]', '1')
                ->assertCount('[data-gov-village] option', 2)
                ->assertSeeIn('[data-gov-help="served_kk"]', 'Sasaran: 25 KK');
            $this->capture($browser, 'filter-aktif-laptop');

            $browser->refresh();
            $this->ready($browser);
            $browser->assertSelected('kecamatan', '32.78.01')->assertSelected('desa', '32.78.01.1004')
                ->assertSelected('kondisi', 'akses_terbatas')->assertSelected('year', '2026')
                ->select('kecamatan', '32.78.02')->assertSelected('desa', '')
                ->assertNotPresent('#dashboard-village option[value="32.78.01.1004"]')
                ->select('kabupaten', '3279')->assertDisabled('#dashboard-village')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled')
                ->assertSeeIn('[data-gov-area]', 'Argasari')->assertSeeIn('[data-gov-chart-total]', '2');
            $browser->assertSelected('kecamatan', '')->assertSelected('desa', '')->press('Terapkan');
            $this->ready($browser);
            $browser->assertQueryStringMissing('desa')->assertQueryStringMissing('kecamatan')
                ->assertVisible('[data-gov-empty]')->assertSeeIn('[data-gov-chart-total]', '0')
                ->assertSeeIn('[data-gov-empty]', 'Tidak ada hasil untuk filter aktif')
                ->assertSeeIn('[data-gov-applied-summary]', 'Kota Banjar • Semua kecamatan • Semua desa/kelurahan')
                ->assertCount('[data-gov-village] option', 1)->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');

            $browser->press('Reset');
            $this->ready($browser);
            $browser->assertQueryStringMissing('year')->assertQueryStringMissing('kabupaten')->assertQueryStringMissing('kondisi')
                ->assertSelected('year', '')->assertSelected('kabupaten', '')->assertSelected('kondisi', '')
                ->assertDisabled('#dashboard-subdistrict')->assertDisabled('#dashboard-village')
                ->assertSeeIn('[data-gov-period]', 'Semua periode')->assertSeeIn('[data-gov-area]', 'Jawa Barat')
                ->assertSeeIn('[data-gov-applied-summary]', $defaultSummary)->assertMissing('[data-gov-empty]')
                ->assertSeeIn('[data-gov-chart-total]', '3')->assertCount('[data-gov-village] option', 3)
                ->assertSeeIn('[data-gov-follow="waiting"]', '1')->assertSeeIn('[data-gov-help="served_kk"]', 'Sasaran: 40 KK');

            $browser->visit('/pemerintah/dashboard?kabupaten=3299')->assertSee('Kabupaten/kota tidak tersedia di katalog wilayah.')
                ->assertAttribute('[data-government-dashboard]', 'data-state', 'error');
        });
    }
}
