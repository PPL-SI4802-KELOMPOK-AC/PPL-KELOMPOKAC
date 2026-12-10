<?php

namespace Tests\Browser\PBI20;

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
}
