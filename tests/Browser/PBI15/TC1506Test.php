<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1506Test extends PBI15TestCase
{
    /** TC-15-06 · Tolak transisi yang melompati tahap */
    public function test_tc_15_06_tolak_transisi_yang_melompati_tahap(): void
    {
        $id = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->assertSelected('tindakan', 'diverifikasi')
                ->assertScript('document.querySelector(\'select[name="tindakan"] option[value="selesai"]\') === null', true);
            $this->postFromBrowser($browser, $id, [422], ['tindakan' => 'selesai', 'status_awal' => 'diajukan'],
                error: 'Tindakan tidak sesuai dengan status atau hasil verifikasi terbaru.');
            $browser->refresh()->assertSeeIn('@status-pengajuan', 'Diajukan');
        });

        $this->assertState($id, 'diajukan', 0);
        $this->assertSame(0, $this->runRows('tindak_lanjut_pengajuan')->count());
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
