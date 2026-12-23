<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1508Test extends PBI15TestCase
{
    /** TC-15-08 · Tolak draf basi */
    public function test_tc_15_08_tolak_draf_basi(): void
    {
        $id = $this->submission(self::CONTINUE, status: 'diverifikasi');

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->press('Simpan draf')->waitFor('@ringkasan-draf');
            $draft = $this->runRows('tindak_lanjut_pengajuan')->sole();
            event($this->transitionEvent($id, 'diverifikasi', 'diproses'));
            $browser->refresh()->waitForText('Status atau hasil verifikasi sudah berubah.')
                ->assertMissing('@terapkan-draf');
            $this->postFromBrowser($browser, $id, [422], ['versi' => 1], '/draf/'.$draft->id.'/terapkan',
                error: 'Status pengajuan sudah berubah. Tinjau ulang draf.');
            $browser->assertSeeIn('@status-pengajuan', 'Diproses');
        });

        $this->assertState($id, 'diproses', 1);
        $this->assertDatabaseHas('tindak_lanjut_pengajuan', ['pengajuan_id' => $id, 'diterapkan_pada' => null]);
        $this->assertSame(1, $this->runRows('notifikasi')->count());
    }
}
