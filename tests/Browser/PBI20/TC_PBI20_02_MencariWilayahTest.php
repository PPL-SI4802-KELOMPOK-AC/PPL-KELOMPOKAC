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
}
