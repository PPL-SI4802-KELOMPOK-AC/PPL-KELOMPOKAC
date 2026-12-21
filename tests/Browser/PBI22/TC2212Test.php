<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2212Test extends PBI22TestCase
{
    public function test_periode_terbalik_ditolak_tanpa_menyimpan_draf(): void
    {
        $filters = $this->validFilters(['judul' => $this->title('invalid-period'), 'periode_awal' => '2026-12-31', 'periode_akhir' => '2026-01-01']);
        $this->assertPreviewErrors($filters, [
            'Periode akhir harus sama dengan atau setelah periode awal.',
        ]);
        $this->assertInvalidWrites($filters, ['periode_akhir']);
        foreach (['periode_awal', 'periode_akhir'] as $field) {
            $invalid = $this->validFilters([$field => '2026-02-30']);
            $this->assertPreviewErrors($invalid, [
                $field === 'periode_awal' ? 'Tanggal awal tidak valid.' : 'Tanggal akhir tidak valid.',
            ]);
            $this->assertInvalidWrites($invalid, [$field]);
        }
        $this->assertSame(0, DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', $filters['judul'])->count());
    }
}
