<?php

namespace Tests\Browser\PBI20;

use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_02_MencariWilayahTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_02(): void
    {
        $actor = $this->actingOfficer();
        // Existing candidates exercise the disabled duplicate option without
        // consuming another village or mutating shared candidate records.
        [$first, $duplicate, $free, $city] = $this->searchFixture();
        $group = $first;
        $duplicateId = (int) $first['candidate_id'];
        $this->assertSame($group['kabupaten'], $first['kabupaten']);
        $this->allowTiDbMutations([[
            'method' => 'POST', 'path' => '/pemerintah/kandidat-prioritas', 'wilayah_id' => $free['id'],
        ]]);

        $nameResults = $this->getJson(self::URL.'/wilayah?q='.urlencode(mb_strtolower($first['name'])))->assertOk();
        $this->assertGreaterThan(0, $nameResults->json('total'));
        $this->assertContains($first['code'], array_column($nameResults->json('data'), 'kode_referensi'));
        $this->getJson(self::URL.'/wilayah?q=%25')->assertOk()->assertJsonPath('total', 0);
        $subdistrictResults = $this->getJson(self::URL.'/wilayah?q='.urlencode($group['subdistrict']))->assertOk();
        $this->assertContains($first['code'], array_column($subdistrictResults->json('data'), 'kode_referensi'));
        $this->assertContains($duplicate['code'], array_column($subdistrictResults->json('data'), 'kode_referensi'));
        $this->assertTrue((bool) collect($subdistrictResults->json('data'))->firstWhere('id', $first['id'])['sudah_ditambahkan']);

        $this->browse(function (Browser $browser) use ($actor, $group, $first, $duplicate, $free, $city) {
            $input = '[data-search-form] input';
            $option = '[data-search-results] input[value="'.$first['id'].'"]';
            $this->open($browser, $actor);
            $browser->click('[data-open-add]')->waitFor('[data-add-dialog][open]')
                ->type($input, mb_strtolower($first['name']))->keys($input, '{enter}');
            $this->searchReady($browser, mb_strtolower($first['name']))
                ->waitFor($option, 45)->assertPresent($option)->assertDisabled($option)
                ->assertSeeIn('[data-search-results]', $first['code']);
            $browser->type($input, mb_strtoupper($first['name']))->press('Cari');
            $this->searchReady($browser, mb_strtoupper($first['name']))
                ->waitFor($option, 45)->assertSeeIn('[data-search-results]', $first['name'])
                ->assertSeeIn('[data-search-results]', 'Sudah ditambahkan')->assertDisabled($option);
            $browser->type($input, $group['subdistrict'])->press('Cari');
            $this->searchReady($browser, $group['subdistrict'])
                ->waitFor($option, 45)->assertSeeIn('[data-search-results]', $first['name'])
                ->assertSeeIn('[data-search-results]', $duplicate['name'])
                ->assertSeeIn('[data-search-results]', $group['kabupaten']);
            $browser->type($input, $group['kabupaten'])->press('Cari');
            $this->searchReady($browser, $group['kabupaten'])
                ->waitFor($option, 45)->assertSeeIn('[data-search-results]', $free['name'])
                ->assertDontSeeIn('[data-search-results]', $city['name']);
            $browser->type($input, $city['kabupaten'])->press('Cari');
            $this->searchReady($browser, $city['kabupaten'])
                ->waitFor('[data-search-results] input[value="'.$city['id'].'"]', 45)
                ->assertSeeIn('[data-search-results]', $city['name'])
                ->assertDontSeeIn('[data-search-results]', $first['code']);
            $browser->type($input, $first['code'])->press('Cari');
            $this->searchReady($browser, $first['code'])
                ->waitForTextIn('[data-search-status]', 'Tidak ada wilayah tersedia yang cocok.', 45)
                ->assertMissing($option)->assertDisabled('[data-add-form] [type=submit]');
            $browser->clear($input)->type($input, $free['name'])->press('Cari');
            $this->searchReady($browser, $free['name'])
                ->waitFor('[data-search-results] input[value="'.$free['id'].'"]', 45)
                ->click('[data-search-results] label:has(input[value="'.$free['id'].'"])')
                ->waitUntil('document.querySelector("[data-search-results] input[value=\\"'.$free['id'].'\\"]")?.checked === true')
                ->pressForChange('Tambahkan kandidat')->waitUntilMissing('[data-add-dialog][open]', 45);
            $candidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $free['id'])->value('id');
            $this->showCandidateRow($browser, $candidate);
            $browser->waitFor('[data-candidate-id="'.$candidate.'"]')
                ->assertSeeIn('[data-candidate-id="'.$candidate.'"]', $free['name']);
        });
        $this->assertSame(1, DB::table('kandidat_prioritas')->where('wilayah_id', $free['id'])->count());
        $this->assertSame(1, DB::table('riwayat_kandidat_prioritas')
            ->where('kandidat_id', DB::table('kandidat_prioritas')->where('wilayah_id', $free['id'])->value('id'))->count());
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $duplicateId, 'wilayah_id' => $first['id']]);
    }

    public function test_checked_region_stays_selected_across_searches_and_pages(): void
    {
        $actor = $this->actingOfficer();
        $group = null;
        $districtSizes = DB::table('wilayah')->selectRaw('LEFT(kode_referensi, 5) AS prefix, COUNT(*) AS total')
            ->groupBy('prefix')->pluck('total', 'prefix');
        foreach (app(LocationCatalog::class)->districts() as $districtCode => $kabupaten) {
            $prefix = substr((string) $districtCode, 0, 2).'.'.substr((string) $districtCode, 2);
            if (($districtSizes[$prefix] ?? 0) <= 20) {
                continue;
            }
            $pageOne = $this->getJson(self::URL.'/wilayah?q='.urlencode($kabupaten))->assertOk();
            $pageTwo = $this->getJson(self::URL.'/wilayah?q='.urlencode($kabupaten).'&page=2')->assertOk();
            $firstFree = collect($pageOne->json('data'))->first(fn (array $row) => ! $row['sudah_ditambahkan']);
            $secondFree = collect($pageTwo->json('data'))->first(fn (array $row) => ! $row['sudah_ditambahkan']);
            if ($pageOne->json('total') > 20 && $pageOne->json('total') <= 40 && $firstFree && $secondFree) {
                $group = ['kabupaten' => $kabupaten, 'first_page' => $firstFree, 'second_page' => $secondFree];
                break;
            }
        }
        $this->assertNotNull($group, 'A two-page authentic catalog search with an available village on each page is required.');
        $search = $group['kabupaten'];
        $searchUrl = self::URL.'/wilayah?q='.urlencode($search);
        $firstPage = $this->getJson($searchUrl)->assertOk();
        $secondPage = $this->getJson($searchUrl.'&page=2')->assertOk();
        $this->assertGreaterThan(20, $firstPage->json('total'));
        $this->assertLessThanOrEqual(40, $firstPage->json('total'));
        $selectedRow = $group['first_page'];
        $anotherRow = $group['second_page'];
        $this->assertSame(false, $selectedRow['sudah_ditambahkan'], 'Page one must include an unused authentic master region.');
        $this->assertSame(false, $anotherRow['sudah_ditambahkan'], 'Page two must include an unused authentic master region.');
        $selected = (int) $selectedRow['id'];
        $another = (int) $anotherRow['id'];
        $this->allowTiDbMutations([
            ['method' => 'POST', 'path' => '/pemerintah/kandidat-prioritas', 'wilayah_id' => $selected],
            ['method' => 'POST', 'path' => '/pemerintah/kandidat-prioritas', 'wilayah_id' => $another],
        ]);
        $option = '[data-search-results] input[value="'.$selected.'"]';
        $anotherOption = '[data-search-results] input[value="'.$another.'"]';
        $selectedName = $selectedRow['nama_wilayah'];
        $anotherName = $anotherRow['nama_wilayah'];

        $this->browse(function (Browser $browser) use ($actor, $search, $option, $anotherOption, $selected, $another, $selectedName, $anotherName) {
            $this->open($browser, $actor);
            $browser->click('[data-open-add]')->waitFor('[data-add-dialog][open]')
                ->type('[data-search-form] input', $search)->press('Cari');
            $this->searchReady($browser, $search)->waitFor($option, 45)->click($option)
                ->click('[data-search-pagination] [data-next]');
            $this->searchReady($browser, $search, 2)->waitFor($anotherOption, 45)
                ->assertSeeIn('[data-search-pagination]', 'Halaman 2 dari 2')
                ->assertSeeIn('[data-add-selection]', $selectedName)->click($anotherOption)
                ->assertSeeIn('[data-add-selection]', '2 wilayah dipilih')
                ->click('[data-search-pagination] [data-prev]');
            $this->searchReady($browser, $search)->waitFor($option, 45)
                ->assertPresent($option.':checked')->type('[data-search-form] input', $anotherName)->press('Cari');
            $this->searchReady($browser, $anotherName)->waitFor($anotherOption, 45)->assertSeeIn('[data-add-selection]', $selectedName)
                ->assertPresent($anotherOption.':checked')->assertPresent('[data-search-pagination][hidden]')
                ->assertMissing($option)->pressForChange('Tambahkan kandidat')
                ->waitUntilMissing('[data-add-dialog][open]', 45);
            $firstCandidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $selected)->value('id');
            $secondCandidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $another)->value('id');
            $this->showCandidateRow($browser, $firstCandidate);
            $browser->waitFor('[data-candidate-id="'.$firstCandidate.'"]')
                ->assertSeeIn('[data-candidate-id="'.$firstCandidate.'"]', $selectedName);
            $this->showCandidateRow($browser, $secondCandidate);
            $browser->waitFor('[data-candidate-id="'.$secondCandidate.'"]')
                ->assertSeeIn('[data-candidate-id="'.$secondCandidate.'"]', $anotherName);
        });
        $this->assertSame(1, DB::table('kandidat_prioritas')->where('wilayah_id', $selected)->count());
        $this->assertSame(1, DB::table('kandidat_prioritas')->where('wilayah_id', $another)->count());
        $this->assertDatabaseHas('kandidat_prioritas', ['wilayah_id' => $selected]);
        $this->assertDatabaseHas('kandidat_prioritas', ['wilayah_id' => $another]);
        $firstCandidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $selected)->value('id');
        $secondCandidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $another)->value('id');
        $this->assertSame(2, DB::table('riwayat_kandidat_prioritas')->whereIn('kandidat_id', [$firstCandidate, $secondCandidate])
            ->where('jenis_aktivitas', 'ditambahkan')->count());
    }

    public function test_tc_pbi20_02_filter_daftar_tidak_mengubah_kandidat(): void
    {
        $actor = $this->actingOfficer();
        $unlit = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->where('w.kondisi_listrik', 'belum_berlistrik')->orderBy('k.posisi')
            ->first(['k.id', 'w.nama_wilayah', 'w.kode_referensi']);
        $this->assertNotNull($unlit, 'A current unlit candidate is required for the read-only filter test.');
        $unlitDistrictPrefix = substr($unlit->kode_referensi, 0, 5);
        $lit = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->where('w.kondisi_listrik', 'sudah_berlistrik')
            ->whereRaw('LEFT(w.kode_referensi, 5) <> ?', [$unlitDistrictPrefix])->orderBy('k.posisi')
            ->first(['k.id', 'w.nama_wilayah', 'w.kode_referensi']);
        $this->assertNotNull($lit, 'A current electrified candidate in another district is required for the read-only filter test.');
        $before = DB::table('kandidat_prioritas')->orderBy('id')->get()->toArray();
        $districtMap = app(LocationCatalog::class)->districts();
        $litDistrict = $districtMap[str_replace('.', '', substr($lit->kode_referensi, 0, 5))];
        $first = '[data-candidate-id="'.$unlit->id.'"]';
        $second = '[data-candidate-id="'.$lit->id.'"]';
        $option = '[data-region-popup] [role="option"]';

        $this->browse(function (Browser $browser) use ($actor, $unlit, $lit, $litDistrict, $first, $second, $option) {
            $this->open($browser, $actor);
            $this->showCandidateRow($browser, (int) $unlit->id);
            $browser->waitFor($first)->type('[data-filter-name]', $unlit->kode_referensi)->waitFor($option, 90)
                ->assertSeeIn($option, $unlit->nama_wilayah)->assertSeeIn($option, $unlit->kode_referensi)
                ->click($option)->waitUntil('document.querySelector("[data-reload]")?.disabled === false', 90)
                ->waitFor($first)->assertMissing($second)->assertAttribute('[data-filter-name]', 'aria-expanded', 'false')
                ->click('[data-clear-region]');
            $this->showCandidateRow($browser, (int) $lit->id);
            $browser->waitFor($second)->select('[data-filter-district]', $litDistrict)
                ->assertVisible($second)->assertMissing($first)->select('[data-filter-district]', '')
                ->select('[data-filter-condition]', 'sudah_berlistrik')->assertVisible($second)->assertMissing($first);
        });
        $this->assertEquals($before, DB::table('kandidat_prioritas')->orderBy('id')->get()->toArray());
    }
}
