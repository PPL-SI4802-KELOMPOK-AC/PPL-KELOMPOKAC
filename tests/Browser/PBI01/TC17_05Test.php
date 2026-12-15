<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

final class TC17_05Test extends PBI01TestCase
{
    /** TC-17-05 | Pengecualian: lintang >90 dan bujur >180 ditolak. */
    public function test_tc_17_05_koordinat_tidak_valid(): void
    {
        $this->assertFormRejected([
            'latitude' => 'Masukkan angka antara -90 dan 90',
            'longitude' => 'Masukkan angka antara -180 dan 180',
        ], 'TC-17-05-validasi-koordinat', function (Browser $browser) {
            $browser->typeSlowly('latitude', '91', $this->typingPause())->pause($this->stepPause());
            $browser->typeSlowly('longitude', '181', $this->typingPause())->pause($this->stepPause());
        });
    }
}
