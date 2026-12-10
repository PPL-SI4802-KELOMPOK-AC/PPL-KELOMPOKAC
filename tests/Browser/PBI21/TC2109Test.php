<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2109Test extends PBI21TestCase
{
    public function test_tahap_dan_tanggal_tidak_valid_ditolak(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signInAndOpen($browser);
            foreach ([['tahap' => 'Tahap Tidak Dikenal'], ['tanggal_progres' => 'bukan-tanggal']] as $invalid) {
                $result = $this->api($browser, 'POST', '/pemerintah/progres-elektrifikasi', $this->payload($invalid));
                $this->assertSame(422, $result['status']);
            }
        });
        $this->assertSame(0, DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])->where('status', 'final')->count());
    }
}
