<?php

namespace Tests\Browser\PBI03;

use Laravel\Dusk\Browser;
use Tests\Browser\MapDuskTestCase;

class PBI03TC0306Test extends MapDuskTestCase
{
    /** TC-03-06 | Negatif: latitude di luar batas tidak dipakai sebagai lokasi. */
    public function test_tc_03_06_koordinat_di_luar_batas_diabaikan(): void
    {
        $invalid = $this->addSampleRegion('3201', 7, [106.8, 200]);

        $this->browse(function (Browser $browser) use ($invalid) {
            $invalidRecord = $this->assertUnlocatedRegion($browser, $invalid, 2);
            $this->assertStringContainsString('tidak lengkap, tidak valid, atau berada di luar batas', $invalidRecord['location_unavailable_reason']);
            $this->assertUnavailableRow($browser, $invalid, 2);
        });
    }
}
