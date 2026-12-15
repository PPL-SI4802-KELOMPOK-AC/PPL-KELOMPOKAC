<?php

namespace Tests\Browser\PBI09;

use Tests\DuskTestCase;

class TC0908_TolakKoordinatTidakLengkapTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_koordinat_tidak_lengkap_ditolak(): void
    {
        $this->assertRejectedDraft(['photos' => 1, 'latitude' => -7.6522], 'Data lokasi belum lengkap.', '/pengajuan/lokasi');
    }
}
