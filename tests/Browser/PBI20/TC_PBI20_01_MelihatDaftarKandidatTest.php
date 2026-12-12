<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_01_MelihatDaftarKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_01_melihat_daftar_di_halaman(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $id = $this->candidate('A');

        $this->browse(function (Browser $browser) use ($id) {
            $this->open($browser);
            $browser->waitFor('[data-candidate-id="'.$id.'"]')->assertSeeIn('[data-rows]', 'Desa A')
                ->assertSeeIn('[data-total]', '1')->assertSeeIn('[data-first]', 'Desa A');
        });
    }

    public function test_ringkasan_kk_memakai_sumber_acuan_yang_sama_dengan_tabel(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $first = $this->candidate('32.05.30.2010');
        $second = $this->candidate('32.78.01.1004');
        $this->candidate('32.10.22.2005');
        DB::table('wilayah')->where('kode_referensi', '32.05.30.2010')->update([
            'jumlah_kk_terdampak' => 99, 'sumber_data' => 'Pendataan lain',
        ]);
        DB::table('wilayah')->where('kode_referensi', '32.78.01.1004')->update([
            'jumlah_kk_terdampak' => 0, 'sumber_data' => 'Dataset_Wilayah_2024_Bersih.csv | periode 2024 | data acuan proyek',
        ]);
        DB::table('wilayah')->where('kode_referensi', '32.10.22.2005')->update([
            'jumlah_kk_terdampak' => 6, 'sumber_data' => 'Dataset_Wilayah_2024_Bersih.csv | periode 2024 | data acuan proyek',
        ]);

        $this->browse(function (Browser $browser) use ($actor, $first, $second) {
            $this->open($browser, $actor);
            $browser->assertSeeIn('[data-top-kk]', '6 KK')
                ->assertSeeIn('[data-top-kk-caption]', '2 dari 3 wilayah memiliki data KK')
                ->assertDontSeeIn('[data-first-code]', '99 KK')
                ->assertSeeIn('[data-candidate-id="'.$first.'"] td:nth-child(4)', '—')
                ->assertSeeIn('[data-candidate-id="'.$second.'"] td:nth-child(4)', '0 KK');
        });
    }
}
