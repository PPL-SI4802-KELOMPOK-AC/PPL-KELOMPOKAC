<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2101Test extends PBI21TestCase
{
    public function test_petugas_membuka_halaman_dan_memilih_wilayah(): void
    {
        $final = $this->finalRecord(['tahap_progres' => 'Survei', 'tanggal_progres' => '2026-12-01']);
        $this->draft(['tahap_progres' => 'Pemasangan'], $this->fixture['society']->id);
        $ownDraft = $this->draft(['tahap_progres' => 'Survei']);

        $this->browse(function (Browser $browser) use ($ownDraft) {
            $this->signInAndOpen($browser);
            $browser->assertSee('Wilayah')->assertPresent('[data-search]')->assertPresent('[data-next]');
            $this->selectRegion($browser);
            $browser->assertSee('Kronologi progres')->assertSee('Survei')->assertSee('Draf')
                ->assertPresent('[data-action="edit"][data-id="'.$ownDraft.'"]');
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $final, 'status' => 'final']);
    }
}
