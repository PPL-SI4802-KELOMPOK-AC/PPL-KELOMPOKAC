<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2107Test extends PBI21TestCase
{
    public function test_draf_lengkap_dapat_difinalkan_dengan_capaian_nol(): void
    {
        $id = $this->draft(['tahap_progres' => 'Survei', 'tanggal_progres' => '2026-12-02', 'capaian_kk' => 0]);
        $this->browse(function (Browser $browser) use ($id) {
            $this->signInAndOpen($browser);
            $result = $this->api($browser, 'POST', "/pemerintah/progres-elektrifikasi/$id/finalisasi");
            $this->assertSame(200, $result['status']);
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $id, 'status' => 'final', 'capaian_kk' => 0,
            'finalized_by' => $this->fixture['staff']->id]);
        $this->assertNotNull(DB::table('progres_elektrifikasi')->where('id', $id)->value('finalized_at'));
    }
}
