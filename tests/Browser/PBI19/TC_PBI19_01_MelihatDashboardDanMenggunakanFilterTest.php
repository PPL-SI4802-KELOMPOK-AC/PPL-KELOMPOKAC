<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\PBI19TestData;

class TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest extends DuskTestCase
{
    use PBI19TestCase;

    /**
     * Skenario ringkas untuk demo:
     * 1. Lihat tampilan wilayah sampai tingkat desa.
     * 2. Reset, lalu lihat tampilan wilayah pada kabupaten/kota lain.
     */
    public function test_tc_pbi19_01_melihat_dua_tampilan_wilayah(): void
    {
        $filters = PBI19TestData::filters();
        $labels = PBI19TestData::searchLabels();
        $this->prepareDemoFixture($filters, linkRegion: true);
        $otherDistrictCode = $this->districtCodeForLabel($labels['other_district']);

        $this->browse(function (Browser $browser) use ($filters, $labels, $otherDistrictCode) {
            $district = '#dashboard-district';
            $subdistrict = '#dashboard-subdistrict';
            $village = '#dashboard-village';
            $conditionLabel = $filters['kondisi'] === 'unknown'
                ? 'Data belum tersedia'
                : config('wilayah.kondisi_listrik')[$filters['kondisi']];

            // Tampilan wilayah 1: kabupaten/kota, kecamatan, dan desa/kelurahan.
            $this->open($browser);
            $browser->assertPathIs('/pemerintah/dashboard')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $this->chooseRegion($browser, $district, $labels['district']);
            $browser->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $this->chooseRegion($browser, $subdistrict, $labels['subdistrict']);
            $this->chooseRegion($browser, $village, $labels['village']);
            $browser->select('year', (string) $filters['year'])
                ->select('kondisi', $filters['kondisi'])
                ->pressForNavigation('Terapkan');

            $this->ready($browser);
            $browser->assertQueryStringHas('kabupaten', $filters['kabupaten'])
                ->assertQueryStringHas('kecamatan', $filters['kecamatan'])
                ->assertQueryStringHas('desa', $filters['desa'])
                ->assertSelected($district, $filters['kabupaten'])
                ->assertSelected($subdistrict, $filters['kecamatan'])
                ->assertSelected($village, $filters['desa'])
                ->assertSeeIn('[data-gov-period]', 'Tahun '.$filters['year'])
                ->assertSeeIn('[data-gov-applied-summary]', $conditionLabel)
                ->assertSeeIn('[data-gov-metric="submitted"]', '2');

            // Tampilan wilayah 2: kembali ke awal, lalu pilih kabupaten/kota lain.
            $browser->pressForNavigation('Reset');
            $this->ready($browser);
            $browser->assertQueryStringMissing('kabupaten')
                ->assertQueryStringMissing('kecamatan')
                ->assertQueryStringMissing('desa')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $this->chooseRegion($browser, $district, $labels['other_district']);
            $browser->pressForNavigation('Terapkan');

            $this->ready($browser);
            $browser->assertQueryStringHas('kabupaten', $otherDistrictCode)
                ->assertQueryStringMissing('kecamatan')
                ->assertQueryStringMissing('desa')
                ->assertSelected($subdistrict, '')
                ->assertSelected($village, '')
                ->assertSeeIn('[data-gov-applied-summary]', $labels['other_district']);
        });
    }

    private function chooseRegion(Browser $browser, string $select, string $name): void
    {
        $browser->click($select)->waitFor($select.'-search');
        $term = mb_strtoupper(mb_substr($name, 0, max(1, mb_strlen($name) - 1)));
        $browser->type($select.'-search', $term)->assertSeeIn($select.'-options', $name);
        $index = $browser->script('return [...document.querySelectorAll('.json_encode($select.'-options [data-index]').')].find(option => option.textContent.trim() === '.json_encode($name).')?.dataset.index')[0];
        $this->assertNotNull($index, 'Pilihan wilayah tidak ditemukan: '.$name);
        $browser->click($select.'-options [data-index="'.$index.'"]');
    }

    private function districtCodeForLabel(string $label): string
    {
        $districts = app(\App\Services\Pengajuan\LocationCatalog::class)->districts();
        $code = array_search($label, $districts, true);
        $this->assertNotFalse($code, 'Kode kabupaten/kota tidak ditemukan: '.$label);

        return (string) $code;
    }
}
