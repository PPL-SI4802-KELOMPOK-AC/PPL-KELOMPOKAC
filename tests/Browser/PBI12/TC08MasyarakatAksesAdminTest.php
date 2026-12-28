<?php

namespace Tests\Browser\PBI12;

class TC08MasyarakatAksesAdminTest extends PBI12TestCase
{
    /** TC-PBI12-08: Masyarakat tidak boleh membuka halaman Admin. */
    public function test_tc_pbi12_08_masyarakat_dilarang_mengakses_admin(): void
    {
        $this->assertForbiddenForResident('/admin/ringkasan');
    }
}
