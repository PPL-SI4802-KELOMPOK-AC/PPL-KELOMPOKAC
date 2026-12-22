<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1501Test extends PBI15TestCase
{
    public function test_tc_15_01_final_verification_allows_follow_up(): void
    {
        $id = $this->submission();
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit('/pemerintah/antrean-pemeriksaan')
                ->clickLink('Lihat detail')->waitForLink('Buka verifikasi')
                ->clickLink('Buka verifikasi')->waitFor('select[name="outcome"]')
                ->select('outcome', 'layak')->press('Finalkan hasil')->waitForDialog()->acceptDialog()
                ->waitForText('Hasil verifikasi berhasil difinalkan.')
                ->clickLink('Buka tindak lanjut')->waitForLocation(self::PAGE.$id)
                ->waitFor('@status-pengajuan')->assertSee('Layak')
                ->assertSeeIn('@status-pengajuan', 'Diajukan');
            $this->assertDatabaseHas('verification_results', ['pengajuan_id' => $id, 'is_final' => true, 'outcome' => 'layak']);
            $this->assertDatabaseCount('notifikasi', 0);
            $this->saveAndApply($browser)
                ->waitForText('Tindak lanjut berhasil disimpan.')->refresh()
                ->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Diajukan → Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-tindak-lanjut"]\').length', 1);
            $this->assertDatabaseCount('notifikasi', 1);
            $browser->clickLink('Kembali ke daftar tindak lanjut')->waitForLink('PLTS-UJI-1')
                ->clickLink('PLTS-UJI-1')->waitForLocation(self::PAGE.$id)
                ->waitFor('@form-tindak-lanjut')->assertSelected('tindakan', 'diproses');
            $this->saveAndApply($browser)
                ->waitForTextIn('@status-pengajuan', 'Diproses')->assertSelected('tindakan', 'selesai');
            $this->saveAndApply($browser)
                ->waitForTextIn('@status-pengajuan', 'Selesai')->assertSeeIn('@status-pengajuan', 'Selesai')
                ->assertMissing('@form-tindak-lanjut');
        });
        $this->assertState($id, 'selesai', 4);
        $this->assertDatabaseCount('notifikasi', 3);
        $this->assertSame(3, DB::table('tindak_lanjut_pengajuan')->whereNotNull('riwayat_status_id')->count());
        $changes = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->where('jenis_tindakan', 'tindak_lanjut');
        $this->assertSame(3, $changes->count());
        $first = $changes->orderBy('id')->first();
        $this->assertEquals($this->fixture['staff']->id, $first->diubah_oleh);
        $this->assertSame('diajukan', $first->status_sebelumnya);
        $this->assertNotEmpty($first->created_at);
    }
}
