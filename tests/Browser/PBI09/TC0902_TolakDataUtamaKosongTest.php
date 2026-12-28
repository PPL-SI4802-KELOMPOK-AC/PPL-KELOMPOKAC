<?php

namespace Tests\Browser\PBI09;

use Tests\DuskTestCase;

class TC0902_TolakDataUtamaKosongTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_data_utama_kosong_ditolak_dan_tetap_draft(): void
    {
        $this->assertRejectedDraft(['summary' => '', 'photos' => 1], 'Data utama pengajuan belum lengkap.', '/pengajuan/lokasi');
    }
}
