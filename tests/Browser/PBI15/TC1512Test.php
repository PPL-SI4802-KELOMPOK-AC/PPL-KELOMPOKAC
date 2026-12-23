<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1512Test extends PBI15TestCase
{
    /** TC-15-12 · Lindungi tindak lanjut yang sudah diterapkan */
    public function test_tc_15_12_lindungi_tindak_lanjut_yang_sudah_diterapkan(): void
    {
        $id = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', 'Catatan penerapan');
            $this->saveAndApply($browser)->waitForTextIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Catatan penerapan')
                ->assertMissing('@ringkasan-draf')->assertDontSeeLink('Ubah draf')->assertDontSee('Hapus draf');
            $draft = (array) $this->runRows('tindak_lanjut_pengajuan')->sole();
            $this->assertNotNull($draft['diterapkan_pada']);
            $history = (array) $this->runRows('riwayat_status_pengajuan')->sole();
            $this->assertEquals($history['id'], $draft['riwayat_status_id']);

            $url = '/draf/'.$draft['id'];
            $message = 'Draf sudah diterapkan dan terkunci.';
            $this->postFromBrowser($browser, $id, [422], [
                '_method' => 'PUT', 'versi' => 1, 'tindakan' => 'diverifikasi', 'status_awal' => 'diajukan',
                'alasan' => 'Perubahan terlarang',
            ], $url, error: $message);
            $this->postFromBrowser($browser, $id, [422], ['_method' => 'DELETE', 'versi' => 1], $url, error: $message);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);
            $this->assertDatabaseHas('riwayat_status_pengajuan', $history);
        });

        $this->assertState($id, 'diverifikasi', 1);
        $this->assertSame(1, $this->runRows('notifikasi')->count());
    }
}
