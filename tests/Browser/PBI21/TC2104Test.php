<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2104Test extends PBI21TestCase
{
    protected const NEEDS_OTHER_REGION_SUBMISSION = true;

    public function test_menolak_pengajuan_dari_wilayah_berbeda(): void
    {
        $submission = $this->submissionForRegion($this->regionB, 'PBI21-UJI-BEDA');
        $this->browse(function (Browser $browser) use ($submission) {
            $this->signInAndOpen($browser);
            $result = $this->api($browser, 'POST', '/pemerintah/progres-elektrifikasi', $this->payload(['pengajuan_id' => $submission]));
            $this->assertSame(422, $result['status']);
            $this->assertStringContainsString('Pengajuan harus berasal', json_encode($result['body']));
        });
        $this->assertSame(0, DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])->count());
    }
}
