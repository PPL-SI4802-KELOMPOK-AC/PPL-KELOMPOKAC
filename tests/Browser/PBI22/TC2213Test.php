<?php

namespace Tests\Browser\PBI22;

use Laravel\Dusk\Browser;

class TC2213Test extends PBI22TestCase
{
    public function test_judul_dan_periode_wajib_kosong_ditolak(): void
    {
        $filters = $this->validFilters(['judul' => '', 'periode_awal' => '', 'periode_akhir' => '']);
        $this->assertPreviewErrors($filters, [
            'Judul laporan wajib diisi.',
            'Periode awal wajib diisi.',
            'Periode akhir wajib diisi.',
        ]);
        $this->assertInvalidWrites($filters, ['judul', 'periode_awal', 'periode_akhir']);
        $longTitle = str_pad($this->title(), 151, 'x');
        $this->assertPreviewErrors($this->validFilters(['judul' => $longTitle]), [
            'Judul laporan maksimal 150 karakter.',
        ]);
        $this->assertInvalidWrites($this->validFilters(['judul' => $longTitle]), ['judul']);
    }
}
