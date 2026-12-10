<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2211Test extends PBI22TestCase
{
    public function test_pengguna_bukan_pemerintah_ditolak_dari_halaman_laporan(): void
    {
        $draft = $this->seedDraft();
        $before = DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first();
        $this->browse(function (Browser $browser) use ($draft) {
            $this->signIn($browser, $this->society, '/');
            foreach ([
                ['GET', '/pemerintah/laporan'],
                ['GET', '/pemerintah/laporan/'.$draft->id],
                ['POST', '/pemerintah/laporan'],
                ['PUT', '/pemerintah/laporan/'.$draft->id],
                ['DELETE', '/pemerintah/laporan/'.$draft->id],
            ] as [$method, $path]) {
                $result = $this->request($browser, $method, $path, $this->validFilters());
                $this->assertContains((int) $result['status'], [401, 403], "$method $path harus ditolak untuk akun Masyarakat.");
            }
        });
        $this->assertSame((array) $before, (array) DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first());
    }
}
