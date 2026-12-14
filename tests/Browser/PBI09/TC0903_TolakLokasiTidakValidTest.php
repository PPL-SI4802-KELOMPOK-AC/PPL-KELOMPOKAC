<?php

namespace Tests\Browser\PBI09;

use Tests\DuskTestCase;

class TC0903_TolakLokasiTidakValidTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_lokasi_tidak_valid_ditolak(): void
    {
        $this->assertRejectedDraft(['address' => 'Alamat tanpa wilayah administratif', 'photos' => 1], 'Data lokasi belum lengkap.', '/pengajuan/lokasi');
    }
}
