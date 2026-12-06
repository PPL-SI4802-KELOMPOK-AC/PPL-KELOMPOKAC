<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1905MelihatDaftarTampilanTersimpan
{
    public function test_tc_pbi1905_melihat_daftar_tampilan_tersimpan(): void
    {
        $this->savedView('Pantauan saya', ['year' => 2026]);
        $this->savedView('Pantauan petugas lain', owner: $this->secondGovernmentUser());

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')->waitForTextIn('[data-saved-items]', 'Pantauan saya')
                ->assertSeeIn('[data-saved-items]', 'Tahun 2026')
                ->assertDontSeeIn('[data-saved-items]', 'Pantauan petugas lain')
                ->assertCount('[data-saved-items] > li', 1);
        });
    }
}
