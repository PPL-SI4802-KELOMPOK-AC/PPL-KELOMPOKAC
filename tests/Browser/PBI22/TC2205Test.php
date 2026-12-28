<?php

namespace Tests\Browser\PBI22;

use App\Services\ProgresElektrifikasi\LaporanProgresElektrifikasi;

class TC2205Test extends PBI22TestCase
{
    public function test_koreksi_final_menggantikan_catatan_yang_dikoreksi(): void
    {
        $fixture = $this->seedCorrectionProgressFixture();
        $filters = $this->validFilters(['kabupaten' => $fixture['region']['district']]);
        $effective = app(LaporanProgresElektrifikasi::class)->terbaruPerWilayahSampai($filters['periode_akhir']);
        $this->assertFalse($effective->contains(fn ($row) => (int) $row->id === $fixture['original_id']));
        $this->assertTrue($effective->contains(fn ($row) => (int) $row->id === $fixture['correction_id']));
        $this->assertPreviewTotal($filters, $effective);
    }
}
