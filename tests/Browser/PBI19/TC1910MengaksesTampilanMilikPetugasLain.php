<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1910MengaksesTampilanMilikPetugasLain
{
    public function test_tc_pbi1910_mengakses_tampilan_milik_petugas_lain(): void
    {
        $id = $this->savedView('Pantauan pribadi');
        $other = $this->secondGovernmentUser();

        $this->browse(function (Browser $browser) use ($id, $other) {
            $browser->loginAs($other)->visit('/pemerintah/dashboard');
            $this->ready($browser);
            $browser->click('[data-saved-list] summary')
                ->waitForTextIn('[data-saved-items]', 'Belum ada tampilan tersimpan.');
            $browser->script('fetch("/pemerintah/dashboard/tampilan/'.$id.'", {headers:{Accept:"application/json"}}).then(r => window.savedStatus = r.status)');
            $browser->waitUntil('window.savedStatus === 404');
            $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $this->fixture['pemerintah']->id]);
        });
    }
}
