<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2210Test extends PBI22TestCase
{
    public function test_petugas_lain_tidak_dapat_membuka_mengubah_atau_menghapus_draf(): void
    {
        $draft = $this->seedDraft();
        $before = DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first();
        $this->browse(function (Browser $browser) use ($draft) {
            $this->signIn($browser, $this->otherGovernment, '/');
            foreach ([
                ['GET', '/pemerintah/laporan/'.$draft->id],
                ['GET', '/pemerintah/laporan/'.$draft->id.'/edit'],
                ['PUT', '/pemerintah/laporan/'.$draft->id],
                ['DELETE', '/pemerintah/laporan/'.$draft->id],
            ] as [$method, $path]) {
                $result = $this->request($browser, $method, $path, $this->validFilters(['judul' => $this->title('unauthorized-update')]));
                $this->assertContains((int) $result['status'], [403, 404], "$method $path harus ditolak untuk petugas lain.");
            }
        });
        $after = DB::table('laporan_elektrifikasi')->where('id', $draft->id)->first();
        $this->assertSame((array) $before, (array) $after, 'Draf harus tetap tidak berubah setelah percobaan akses petugas lain.');
    }
}
