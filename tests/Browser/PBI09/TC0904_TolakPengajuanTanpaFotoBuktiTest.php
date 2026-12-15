<?php

namespace Tests\Browser\PBI09;

use Tests\DuskTestCase;

class TC0904_TolakPengajuanTanpaFotoBuktiTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_pengajuan_tanpa_foto_bukti_ditolak(): void
    {
        $this->assertRejectedDraft([], 'Bukti wajib belum lengkap', '/pengajuan/lokasi/bukti');
    }
}
