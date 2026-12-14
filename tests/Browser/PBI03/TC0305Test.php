<?php

namespace Tests\Browser\PBI03;

use Laravel\Dusk\Browser;
use Tests\Browser\MapDuskTestCase;

class PBI03TC0305Test extends MapDuskTestCase
{
    /** TC-03-05 | Negatif: wilayah tanpa koordinat tetap ada di daftar dan ringkasan. */
    public function test_tc_03_05_wilayah_tanpa_koordinat_tetap_dicantumkan(): void
    {
        foreach (['3201', '3202', '3203'] as $district) {
            $this->addSampleRegion($district, 10);
        }
        $missing = $this->addSampleRegion('3204', 5, null, true);

        $this->browse(function (Browser $browser) use ($missing) {
            $missingRecord = $this->assertUnlocatedRegion($browser, $missing, 5);
            $this->assertNotEmpty($missingRecord['location_unavailable_reason']);
            $this->assertUnavailableRow($browser, $missing, 5);
        });
    }
}
