<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2110Test extends PBI21TestCase
{
    public function test_kronologi_diurutkan_berdasarkan_tanggal_lalu_id(): void
    {
        $older = $this->draft(['tahap_progres' => 'Survei', 'tanggal_progres' => '2026-11-30']);
        $sameDateFirst = $this->draft(['tahap_progres' => 'Pemasangan', 'tanggal_progres' => '2026-12-01']);
        $sameDateLast = $this->draft(['tahap_progres' => 'Selesai', 'tanggal_progres' => '2026-12-01']);

        $this->browse(function (Browser $browser) use ($sameDateFirst, $sameDateLast, $older) {
            $this->signInAndOpen($browser);
            $result = $this->api($browser, 'GET', '/pemerintah/progres-elektrifikasi/data/'.$this->regionA);
            $ids = array_column($result['body']['catatan'], 'id');
            $this->assertSame([$sameDateLast, $sameDateFirst, $older], $ids);
        });
    }
}
