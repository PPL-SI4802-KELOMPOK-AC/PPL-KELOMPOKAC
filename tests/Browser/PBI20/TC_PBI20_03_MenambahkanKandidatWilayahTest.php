<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_03_MenambahkanKandidatWilayahTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_03(): void
    {
        $actor = $this->actingOfficer();
            $region = $this->region('A');
            $regionName = $this->fixtureRegionMetadata('A')['name'];
            $selection = '[data-search-results] input[value="'.$region.'"]';
            $this->allowTiDbMutations([[
                'method' => 'POST', 'path' => '/pemerintah/kandidat-prioritas', 'wilayah_id' => $region,
            ]]);

            $this->browse(function (Browser $browser, Browser $second) use ($actor, $selection, $region, $regionName) {
                $this->open($second, $actor);
                $second->click('[data-open-add]')->type('[data-search-form] [name=q]', $regionName)->press('Cari');
                $this->searchReady($second, $regionName)->waitFor($selection, 45)->click($selection);

                $this->open($browser, $actor);
                $browser->click('[data-open-add]')->type('[data-search-form] [name=q]', $regionName)->press('Cari');
                $this->searchReady($browser, $regionName)->waitFor($selection, 45)->click($selection)->pressForChange('Tambahkan kandidat')
                    ->waitUntilMissing('[data-add-dialog][open]', 45);
                $candidate = (int) DB::table('kandidat_prioritas')->where('wilayah_id', $region)->value('id');
                $this->showCandidateRow($browser, $candidate);
                $browser->waitForTextIn('[data-candidate-id="'.$candidate.'"]', $regionName)
                    ->assertSeeIn('[data-total]', number_format(DB::table('kandidat_prioritas')->count(), 0, ',', '.'));

                $second->pressForChange('Tambahkan kandidat')->waitForTextIn('[data-add-error]', 'Wilayah sudah menjadi kandidat.', 45);
                $second->click('[data-add-dialog] [data-close]')->click('[data-open-add]')
                    ->type('[data-search-form] [name=q]', $regionName)->press('Cari');
                $this->searchReady($second, $regionName)->waitForTextIn('[data-search-results]', 'Sudah ditambahkan', 45)
                    ->assertDisabled($selection);
            });

            $candidate = DB::table('kandidat_prioritas')->where('wilayah_id', $region)->firstOrFail();
            $this->assertSame(1, DB::table('kandidat_prioritas')->where('wilayah_id', $region)->count());
            $this->assertSame(1, DB::table('riwayat_kandidat_prioritas')->where('kandidat_id', $candidate->id)->count());
            $this->assertDatabaseHas('kandidat_prioritas', ['id' => $candidate->id, 'wilayah_id' => $region, 'posisi' => $candidate->posisi]);
            $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $candidate->id, 'user_id' => $actor->id, 'jenis_aktivitas' => 'ditambahkan']);

    }
}
