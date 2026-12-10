<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_04(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $reported = $this->candidate('32.05.30.2010');
        $missing = $this->candidate('B');
        $wilayah = DB::table('wilayah')->where('kode_referensi', '32.05.30.2010');
        $wilayah->update([
            'jumlah_kk_terdampak' => 0,
            'sumber_data' => 'Dataset_Wilayah_2024_Bersih.csv; periode 2024; data acuan proyek',
        ]);
        DB::table('pengajuan_plts')->insert(['wilayah_id' => $wilayah->value('id'), 'status_terkini' => 'diajukan']);

        $this->browse(function (Browser $browser) use ($actor, $reported, $missing) {
            $this->open($browser, $actor);
            $browser->assertSeeIn('.pbi20-source', 'dataset acuan 2024');
            $this->openDetail($browser, $reported);
            $browser->assertSeeIn('[data-identity-values]', '32.05.30.2010')
                ->assertSeeIn('[data-identity-values]', 'Kabupaten Garut')
                ->assertSeeIn('[data-indicator-values] div:first-child dd', '0 KK')
                ->assertSeeIn('[data-submission-values] div:first-child dt', 'Diajukan')
                ->assertSeeIn('[data-submission-values] div:first-child dd', '1')
                ->assertDontSeeIn('[data-detail-content]', 'Sumber data');

            foreach ([2 => 'Jarak Jaringan', 3 => 'Akses Jalan', 4 => 'Potensi Surya'] as $index => $label) {
                $item = '[data-indicator-values] div:nth-child('.$index.')';
                $browser->assertSeeIn($item.' dt', $label)->assertSeeIn($item.' dd', 'Belum tersedia');
            }
            $browser->click('[data-detail-dialog] [data-close]');
            $this->openDetail($browser, $missing);
            $browser->assertSeeIn('[data-indicator-values] div:first-child dd', 'Belum tersedia');
        });
    }
}
