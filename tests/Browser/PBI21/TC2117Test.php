<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2117Test extends PBI21TestCase
{
    public function test_ringkasan_menghitung_satu_final_efektif_per_wilayah(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signInAndOpen($browser);
            $before = $this->totals($browser);
            $today = now('Asia/Jakarta');
            $this->finalRecord(['tanggal_progres' => $today->copy()->subDays(2)->toDateString(), 'capaian_kk' => 2]);
            $original = $this->finalRecord([
                'tanggal_progres' => $today->toDateString(), 'tahap_progres' => 'Pemasangan', 'capaian_kk' => 12,
            ]);
            $this->draft(['tanggal_progres' => $today->toDateString(), 'tahap_progres' => 'Selesai', 'capaian_kk' => 99]);
            $browser->refresh()->waitFor('[data-region-id]', 30);
            $this->assertSame([$before[0] + 1, $before[1], $before[2] + 12], $this->totals($browser));

            // Tanggal koreksi lebih awal agar tes mendeteksi bila catatan asal masih dihitung.
            $this->finalRecord([
                'tanggal_progres' => $today->copy()->subDay()->toDateString(),
                'tahap_progres' => 'Selesai', 'capaian_kk' => 8,
                'dikoreksi_dari_id' => $original, 'alasan_koreksi' => $this->testNote('Koreksi rekap'),
            ]);
            $browser->refresh()->waitFor('[data-region-id]', 30);
            $this->assertSame([$before[0], $before[1] + 1, $before[2] + 8], $this->totals($browser));
        });
    }

    private function totals(Browser $browser): array
    {
        $values = [];
        foreach (['active', 'completed', 'served'] as $metric) {
            $text = $browser->text('[data-total="'.$metric.'"]');
            $this->assertMatchesRegularExpression('/^[0-9.]+$/', $text);
            $values[] = (int) str_replace('.', '', $text);
        }

        return $values;
    }
}
