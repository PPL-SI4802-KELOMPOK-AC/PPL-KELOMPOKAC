<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1301Test extends PBI13TestCase
{
    public function test_tc_13_01_antrean_menampilkan_pengajuan_terkirim_tanpa_draf(): void
    {
        $submitted = $this->submission('PLTS-UJI-001');
        $draft = $this->submission('DRAF-UJI-001', 'draft');

        $this->browse(function (Browser $browser) use ($submitted, $draft) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->clickLink('Antrean pemeriksaan')->assertPathIs(self::QUEUE)
                ->assertSeeIn($this->row($submitted), 'PLTS-UJI-001')
                ->assertSeeIn($this->row($submitted), 'Diajukan')
                ->assertMissing($this->row($draft));
        });
    }
}
