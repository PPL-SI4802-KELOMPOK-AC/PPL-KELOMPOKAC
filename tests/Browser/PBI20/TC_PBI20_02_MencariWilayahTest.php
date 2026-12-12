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
        $region = $this->region('32.05.30.2010');
        DB::table('wilayah')->where('id', $region)->update(['nama_wilayah' => 'Desa Awassagara']);
        $this->region('B');

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->click('[data-open-add]')->waitFor('[data-add-dialog][open]')
                ->type('[data-search-form] input', 'Awassagara')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertDontSeeIn('[data-search-results]', 'Desa B')
                ->type('[data-search-form] input', 'TidakDitemukan')->press('Cari')
                ->waitForTextIn('[data-search-status]', 'Tidak ada wilayah tersedia yang cocok.')
                ->type('[data-search-form] input', '32.05.30.2010')->press('Cari')
                ->waitForTextIn('[data-search-results]', 'Desa Awassagara')
                ->assertSeeIn('[data-search-results]', '32.05.30.2010');
        });

        $this->assertDatabaseCount('kandidat_prioritas', 0);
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
