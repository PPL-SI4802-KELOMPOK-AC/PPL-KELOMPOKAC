<?php

namespace Tests\Browser\PBI12;

class TC07MasyarakatAksesPemerintahTest extends PBI12TestCase
{
    /** TC-PBI12-07: Masyarakat tidak boleh membuka halaman Pemerintah. */
    public function test_tc_pbi12_07_masyarakat_dilarang_mengakses_pemerintah(): void
    {
        $this->assertForbiddenForResident('/pemerintah/wilayah');
    }
}
