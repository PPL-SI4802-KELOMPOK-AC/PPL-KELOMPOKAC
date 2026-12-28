<?php

namespace Tests\Browser\PBI09;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC0907_KirimDenganKoordinatOpsionalKosongTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_pengajuan_dapat_dikirim_tanpa_koordinat(): void
    {
        $this->assertDraftSubmitted(['photos' => 1], function (Browser $browser) {
            $browser
                ->pause($this->demoPauseDuration())
                ->assertSee('Tidak diisi (opsional)');
        });
    }
}
