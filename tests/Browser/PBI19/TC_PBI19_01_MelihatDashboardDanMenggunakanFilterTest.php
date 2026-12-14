<?php

namespace Tests\Browser\PBI19;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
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
            $browser->assertPathIs('/pemerintah/dashboard')->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $browser->select('kabupaten', '3278')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $browser->select('kecamatan', '32.78.01')
                ->select('desa', '32.78.01.1004')
                ->select('year', '2026')
                ->select('kondisi', 'akses_terbatas');
            $browser->pressForNavigation('Terapkan');

            $this->ready($browser);
            $browser->assertQueryStringHas('desa', '32.78.01.1004');
            $browser->assertSeeIn('[data-gov-period]', 'Tahun 2026')
                ->assertSeeIn('[data-gov-applied-summary]', 'Akses listrik terbatas')
                ->assertSeeIn('[data-gov-metric="submitted"]', '2');
            $browser->pressForNavigation('Reset');

            $this->ready($browser);
            $browser->assertQueryStringMissing('desa')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3');
        });
    }

    public function test_pencarian_filter_menjaga_hierarki_dan_kode_pada_tampilan_tersimpan(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update([
            'kode_referensi' => '32.78.01.1004',
            'kondisi_listrik' => 'akses_terbatas',
        ]);

        $this->browse(function (Browser $browser) {
            $district = '#dashboard-district';
            $subdistrict = '#dashboard-subdistrict';
            $village = '#dashboard-village';

            $browser->disableFitOnFailure();
            $this->open($browser);
            $browser->assertDisabled($subdistrict)->assertDisabled($village);
            $browser->keys($district, '{enter}')->waitFor($district.'-search');
            $browser->assertSeeIn($district.'-options', 'Semua kabupaten/kota');
            $browser->type($district.'-search', '3278');
            $browser->assertSee('Tidak ada wilayah yang cocok.')->assertSelected($district, '');
            $browser->keys($district.'-search', '{escape}')->assertAttribute($district, 'aria-expanded', 'false');

            $browser->keys($district, '{arrow_down}')->type($district.'-search', 'kOtA tAsIkMaLaYa')
                ->assertSeeIn($district.'-options', 'Kota Tasikmalaya')->keys($district.'-search', '{enter}');
            $browser->assertSelected($district, '3278')->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $this->chooseRegion($browser, $subdistrict, 'hIdEuNg', 'Cihideung');
            $this->chooseRegion($browser, $village, 'gAsArI', 'Argasari');
            $browser->assertSelected($village, '32.78.01.1004');

            $this->chooseRegion($browser, $subdistrict, 'pEdEs', 'Cipedes');
            $browser->assertSelected($village, '');
            $browser->click($village)->assertSeeIn($village.'-options', 'Semua desa/kelurahan');
            $browser->type($village.'-search', 'Argasari')->assertSee('Tidak ada wilayah yang cocok.');
            $browser->keys($village.'-search', '{escape}');

            $this->chooseRegion($browser, $district, 'kota banj', 'Kota Banjar');
            $browser->assertSelected($subdistrict, '')->assertSelected($village, '')->assertDisabled($village);
            $browser->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $browser->click($subdistrict)->assertSeeIn($subdistrict.'-options', 'Semua kecamatan');
            $browser->type($subdistrict.'-search', 'Cihideung')->assertSee('Tidak ada wilayah yang cocok.');
            $browser->keys($subdistrict.'-search', '{escape}')->assertQueryStringMissing('kabupaten');

            $this->chooseRegion($browser, $district, 'kota tasik', 'Kota Tasikmalaya');
            $browser->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $this->chooseRegion($browser, $subdistrict, 'Cihideung', 'Cihideung');
            $this->chooseRegion($browser, $village, 'Argasari', 'Argasari');
            $browser->select('year', '2026')->select('kondisi', 'akses_terbatas')->pressForNavigation('Terapkan');
            $this->ready($browser);
            $browser->assertQueryStringHas('kabupaten', '3278')
                ->assertQueryStringHas('kecamatan', '32.78.01')
                ->assertQueryStringHas('desa', '32.78.01.1004');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2');
            $browser->press('Simpan Tampilan')->type('#gov-saved-name', 'Filter pencarian wilayah');
            $browser->pressForChange('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-items]', 'Filter pencarian wilayah');

            $this->assertDatabaseHas('government_dashboard_views', [
                'name' => 'Filter pencarian wilayah',
                'year' => 2026, 'kabupaten' => '3278', 'kecamatan' => '32.78.01',
                'desa' => '32.78.01.1004', 'kondisi' => 'akses_terbatas',
            ]);

            $browser->pressForNavigation('Reset');
            $this->ready($browser);
            $browser->assertSelected($district, '')->assertDisabled($subdistrict)->assertDisabled($village);
            $browser->assertQueryStringMissing('kabupaten')
                ->assertQueryStringMissing('kecamatan')
                ->assertQueryStringMissing('desa');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3')
                ->waitForTextIn('[data-saved-items]', 'Filter pencarian wilayah');
            $browser->pressForNavigation('[aria-label="Buka Filter pencarian wilayah"]')
                ->waitUntil('new URLSearchParams(location.search).get("desa") === "32.78.01.1004"');
            $this->ready($browser);
            $browser->assertSelected($district, '3278')
                ->assertSelected($subdistrict, '32.78.01')
                ->assertSelected($village, '32.78.01.1004');
            $browser->assertSelected('year', '2026')->assertSelected('kondisi', 'akses_terbatas');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2');

            (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true,
            ]);
            $browser->scrollIntoView($district)->click($district);
            $browser->waitFor($district.'-search')
                ->assertScript(
                '(() => {
                    const rect = document.querySelector("#dashboard-district-search").parentElement.getBoundingClientRect();
                    return rect.left >= 0 && rect.right <= window.innerWidth && rect.top >= 0 && rect.bottom <= window.innerHeight;
                })()',
                true,
            );
        });
    }

    private function chooseRegion(Browser $browser, string $select, string $term, string $name): void
    {
        $browser->click($select)->waitFor($select.'-search');
        $browser->type($select.'-search', $term)->assertSeeIn($select.'-options', $name);
        $browser->click($select.'-options [data-index="0"]');
    }
}
