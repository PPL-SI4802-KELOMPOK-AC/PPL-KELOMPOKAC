<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2118Test extends PBI21TestCase
{
    public function test_indikator_mengikuti_finalisasi_dan_koreksi_wilayah(): void
    {
        $today = now('Asia/Jakarta');
        $id = $this->draft([
            'tanggal_progres' => $today->toDateString(), 'tahap_progres' => 'Survei', 'capaian_kk' => 0,
        ]);
        $this->browse(function (Browser $browser) use ($id, $today) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $current = '[data-stages] [aria-current="step"]';
            $browser->assertSeeIn('[data-stage-empty]', 'Belum ada progres final')->assertMissing($current);
            $browser->script('window.confirm = () => true');
            $browser->click('[data-action="finalize"][data-id="'.$id.'"]')
                ->waitForTextIn($current, 'Survei', 30);

            $this->finalRecord([
                'tanggal_progres' => $today->copy()->subDay()->toDateString(),
                'tahap_progres' => 'Pemasangan', 'capaian_kk' => 3,
                'dikoreksi_dari_id' => $id, 'alasan_koreksi' => $this->testNote('Koreksi tahap'),
            ]);
            $this->draft(['tanggal_progres' => $today->toDateString(), 'tahap_progres' => 'Selesai']);
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->assertSeeIn($current, 'Pemasangan');
        });
    }
}
