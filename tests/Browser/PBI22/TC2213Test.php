<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2213Test extends PBI22TestCase
{
    public function test_judul_dan_periode_wajib_kosong_ditolak(): void
    {
        $filters = $this->validFilters(['judul' => '', 'periode_awal' => '', 'periode_akhir' => '']);
        $this->browse(function (Browser $browser) use ($filters) {
            $this->signIn($browser, path: '/pemerintah/laporan/buat');
            $result = $this->getFollowingRedirect($browser, '/pemerintah/laporan/pratinjau?'.http_build_query($filters));
            $this->assertSame(200, (int) $result['status']);
            $this->assertStringContainsString('The judul field is required.', $result['body']);
            $this->assertStringContainsString('The periode awal field is required.', $result['body']);
            $this->assertStringContainsString('The periode akhir field is required.', $result['body']);
        });
        $this->assertSame(0, DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', 'like', $this->runMarker.'%')->count());
    }
}
