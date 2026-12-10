<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1314Test extends PBI13TestCase
{
    public function test_tc_13_14_antrean_kosong_menampilkan_pesan(): void
    {
        $this->submission('DRAF-UJI-001', 'draft');
        $this->submission('PLTS-UJI-FINAL', 'diverifikasi');

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->assertPathIs(self::QUEUE)->assertSee('Antrean masih kosong')
                ->assertSee('Belum ada pengajuan di halaman ini.')->assertMissing('[data-inspection-select]');
        });
    }
}
