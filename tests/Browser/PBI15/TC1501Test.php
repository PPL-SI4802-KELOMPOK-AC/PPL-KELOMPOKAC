<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1501Test extends PBI15TestCase
{
    public function test_tc_15_01_final_verification_allows_follow_up(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit('/pemerintah/antrean-pemeriksaan')
                ->clickLink('Lihat detail')->clickLink('Buka tindak lanjut')->press('Konfirmasi verifikasi')
                ->waitForText('Tindak lanjut berhasil disimpan.')->refresh()
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diajukan → Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-tindak-lanjut"]\').length', 1)
                ->clickLink('Kembali ke daftar tindak lanjut')->clickLink('PLTS-UJI-1')
                ->press('Mulai tindak lanjut')->assertSeeIn('@status-pengajuan', 'Diproses')
                ->press('Selesaikan tindak lanjut')->assertSeeIn('@status-pengajuan', 'Selesai')
                ->assertMissing('@form-tindak-lanjut');
        });
        $this->assertState($id, 'selesai', 3);
        $first = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->orderBy('id')->first();
        $this->assertEquals($this->fixture['staff']->id, $first->diubah_oleh);
        $this->assertSame('diajukan', $first->status_sebelumnya);
        $this->assertNotEmpty($first->created_at);
    }
}
