<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_02_MencariWilayahTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_02(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $region = $this->region('32.05.30.2010');
        DB::table('wilayah')->where('id', $region)->update(['nama_wilayah' => 'Desa Awassagara']);
        $city = $this->region('32.78.01.1004');
        DB::table('wilayah')->where('id', $city)->update(['nama_wilayah' => 'Kelurahan Argasari']);
        $duplicate = $this->candidate('32.05.30.2001');
        DB::table('wilayah')->where('kode_referensi', '32.05.30.2001')->update(['nama_wilayah' => 'Awassagara Lama']);
        $duplicateRegion = DB::table('wilayah')->where('kode_referensi', '32.05.30.2001')->value('id');
        $this->region('B');

        $this->getJson(self::URL.'/wilayah?q=a')->assertOk()->assertJsonPath('total', 4);
        $this->getJson(self::URL.'/wilayah?q=%25')->assertOk()->assertJsonPath('total', 0);
        $this->getJson(self::URL.'/wilayah?q=Awassagara')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.kecamatan', 'Cikelet')
            ->assertJsonPath('data.0.kabupaten', 'Kabupaten Garut')
            ->assertJsonPath('data.0.sudah_ditambahkan', true);

        $this->browse(function (Browser $browser) use ($actor, $region, $duplicateRegion) {
            $input = '[data-search-form] input';
            $option = '[data-search-results] input[value="'.$region.'"]';
            $this->open($browser, $actor);
            $browser->click('[data-open-add]')->waitFor('[data-add-dialog][open]')
                ->type($input, 'Desa Awassagara')->keys($input, '{enter}')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertPresent($option)
                ->assertDontSeeIn('[data-search-results]', 'Awassagara Lama')
                ->type($input, 'Desa Awassagara')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertPresent($option)
                ->assertDontSeeIn('[data-search-results]', 'Awassagara Lama')
                ->type($input, 'WaSSa')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertDontSeeIn('[data-search-results]', 'Desa B')
                ->assertSeeIn('[data-search-results]', 'Awassagara Lama')
                ->assertSeeIn('[data-search-results]', 'Sudah ditambahkan')
                ->assertDisabled('[data-search-results] input[value="'.$duplicateRegion.'"]')
                ->assertSeeIn('[data-search-results]', '32.05.30.2010')
                ->assertSeeIn('[data-search-results]', 'Kecamatan Cikelet')
                ->type($input, 'iKeLeT')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertSeeIn('[data-search-results]', 'Awassagara Lama')
                ->type($input, 'GaRu')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertDontSeeIn('[data-search-results]', 'Kelurahan Argasari')
                ->type($input, 'kOtA tAsIk')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Kelurahan Argasari')
                ->assertSeeIn('[data-search-results]', 'Kota Tasikmalaya')
                ->assertDontSeeIn('[data-search-results]', 'Desa Awassagara')
                ->type($input, '32.05.30.2010')->press('Cari')
                ->waitForTextIn('[data-search-status]', 'Tidak ada wilayah tersedia yang cocok.')
                ->assertMissing('[data-search-results] input')
                ->assertDisabled('[data-add-form] [type=submit]')
                ->clear($input)->press('Cari')->waitFor($option);
        });

        $this->assertDatabaseCount('kandidat_prioritas', 1);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $duplicate, 'posisi' => 1]);
    }

    public function test_checked_region_stays_selected_across_searches_and_pages(): void
    {
        $actor = $this->user();
        foreach (range(1, 21) as $index) {
            $id = $this->region('UJI-'.$index);
            DB::table('wilayah')->where('id', $id)->update([
                'nama_wilayah' => sprintf('Pilihan wilayah %02d', $index),
            ]);
        }
        $selected = DB::table('wilayah')->where('kode_referensi', 'UJI-1')->value('id');
        $another = DB::table('wilayah')->where('kode_referensi', 'UJI-21')->value('id');
        $option = '[data-search-results] input[value="'.$selected.'"]';
        $anotherOption = '[data-search-results] input[value="'.$another.'"]';

        $this->browse(function (Browser $browser) use ($actor, $option, $anotherOption) {
            $this->open($browser, $actor);
            $browser->click('[data-open-add]')->waitFor($option)->click($option)
                ->click('[data-search-pagination] [data-next]')
                ->waitForTextIn('[data-search-results]', 'Pilihan wilayah 21')
                ->assertSeeIn('[data-search-pagination]', 'Halaman 2 dari 2')
                ->assertSeeIn('[data-add-selection]', 'Pilihan wilayah 01')
                ->click($anotherOption)
                ->assertSeeIn('[data-add-selection]', '2 wilayah dipilih')
                ->click('[data-search-pagination] [data-prev]')
                ->waitFor($option)->assertPresent($option.':checked')
                ->type('[data-search-form] input', 'wilayah 21')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Pilihan wilayah 21')
                ->assertSeeIn('[data-add-selection]', 'Pilihan wilayah 01')
                ->assertPresent($anotherOption.':checked')
                ->assertPresent('[data-search-pagination][hidden]')
                ->assertMissing($option)
                ->pressForChange('Tambahkan kandidat')
                ->waitUntilMissing('[data-add-dialog][open]')
                ->waitForTextIn('[data-rows]', 'Pilihan wilayah 01')
                ->assertSeeIn('[data-rows]', 'Pilihan wilayah 21');
        });

        $this->assertDatabaseCount('kandidat_prioritas', 2);
        $this->assertDatabaseHas('kandidat_prioritas', ['wilayah_id' => $selected, 'posisi' => 1]);
        $this->assertDatabaseHas('kandidat_prioritas', ['wilayah_id' => $another, 'posisi' => 2]);
    }

    public function test_tc_pbi20_02_filter_daftar_tidak_mengubah_kandidat(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $garut = $this->candidate('32.05.30.2010');
        $tasikmalaya = $this->candidate('32.78.01.1004');
        DB::table('wilayah')->where('kode_referensi', '32.05.30.2010')
            ->update(['nama_wilayah' => 'Awassagara', 'kondisi_listrik' => 'belum_berlistrik']);
        DB::table('wilayah')->where('kode_referensi', '32.78.01.1004')
            ->update(['nama_wilayah' => 'Argasari', 'kondisi_listrik' => 'sudah_berlistrik']);

        $first = '[data-candidate-id="'.$garut.'"]';
        $second = '[data-candidate-id="'.$tasikmalaya.'"]';
        $option = '[data-region-popup] [role="option"]';

        $this->browse(function (Browser $browser) use ($actor, $first, $second, $option) {
            $this->open($browser, $actor);
            $browser->waitFor($first)->assertVisible($second)
                ->type('[data-filter-name]', '32.05.30.2010')->waitFor($option)
                ->assertSeeIn($option, 'Awassagara')->assertSeeIn($option, '32.05.30.2010')
                ->click($option)
                ->waitUntil('document.querySelector("[data-reload]")?.disabled === false')
                ->waitFor($first)->assertMissing($second)
                ->assertAttribute('[data-filter-name]', 'aria-expanded', 'false')
                ->click('[data-clear-region]')->waitFor($second)->assertVisible($first)
                ->select('[data-filter-district]', 'Kabupaten Garut')
                ->assertVisible($first)->assertMissing($second)
                ->select('[data-filter-district]', '')
                ->select('[data-filter-condition]', 'sudah_berlistrik')
                ->assertVisible($second)->assertMissing($first);
        });

        $this->assertDatabaseCount('kandidat_prioritas', 2);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $garut, 'posisi' => 1]);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $tasikmalaya, 'posisi' => 2]);
    }
}
