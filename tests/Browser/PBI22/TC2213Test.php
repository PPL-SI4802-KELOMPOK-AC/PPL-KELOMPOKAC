<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2213Test extends PBI22TestCase
{
    public function test_judul_dan_periode_wajib_kosong_ditolak(): void
    {
        $filters = $this->validFilters(['judul' => '', 'periode_awal' => '', 'periode_akhir' => '']);
        $this->assertPreviewErrors($filters, [
            'The judul field is required.',
            'The periode awal field is required.',
            'The periode akhir field is required.',
        ]);
        $this->assertSame(0, DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', 'like', $this->runMarker.'%')->count());
    }
}
