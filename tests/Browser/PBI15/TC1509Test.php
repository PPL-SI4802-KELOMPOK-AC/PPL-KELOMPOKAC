<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1509Test extends PBI15TestCase
{
    /** TC-15-09 · Kirim ulang penerapan yang sama */
    public function test_tc_15_09_kirim_ulang_penerapan_yang_sama(): void
    {
        $id = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->press('Simpan draf')->waitFor('@ringkasan-draf');
            $draft = $this->runRows('tindak_lanjut_pengajuan')->sole();
            $url = '/draf/'.$draft->id.'/terapkan';
            $this->postFromBrowser($browser, $id, [200], ['versi' => 1], $url);
            $historyId = $this->runRows('riwayat_status_pengajuan')->sole()->id;
            $this->postFromBrowser($browser, $id, [200], ['versi' => 1], $url);
            $browser->refresh()->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-tindak-lanjut"]\').length', 1);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', ['id' => $draft->id, 'riwayat_status_id' => $historyId]);
            $this->assertDatabaseHas('notifikasi', ['riwayat_status_id' => $historyId]);
        });

        $this->assertState($id, 'diverifikasi', 1);
        $this->assertSame(1, $this->runRows('tindak_lanjut_pengajuan')->count());
        $this->assertSame(1, $this->runRows('notifikasi')->count());
    }
}
