<?php

namespace Tests\Browser\PBI22;

use App\Services\ProgresElektrifikasi\LaporanProgresElektrifikasi;

class TC2204Test extends PBI22TestCase
{
    public function test_draf_progres_diabaikan_dalam_laporan(): void
    {
        $fixture = $this->seedDraftProgressFixture();
        $filters = $this->validFilters(['kabupaten' => $fixture['region']['district']]);
        $effective = app(LaporanProgresElektrifikasi::class)->terbaruPerWilayahSampai($filters['periode_akhir']);
        $this->assertFalse($effective->contains(fn ($row) => (int) $row->id === $fixture['id']), 'Progres draft tidak boleh masuk daftar progres final efektif.');
        $this->assertPreviewTotal($filters, $effective);
    }
}
