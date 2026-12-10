<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI19_06_MemvalidasiKepemilikanDanIndikatorTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_06_memvalidasi_kepemilikan_dan_indikator(): void
    {
        $id = $this->savedView('Pantauan pribadi', ['kabupaten' => '3279']);
        $other = $this->secondGovernmentUser();

        $this->browse(function (Browser $browser) use ($id, $other) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')
                ->waitFor('[aria-label="Buka Pantauan pribadi"]')
                ->pressForNavigation('[aria-label="Buka Pantauan pribadi"]')
                ->waitUntil('new URLSearchParams(location.search).get("kabupaten") === "3279"');
            $this->ready($browser);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '0')
                ->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');
            $metrics = $this->dashboardData($browser)['metrics'];
            $this->assertSame(0, $metrics['submitted']);
            $this->assertNull($metrics['served_kk']);

            $browser->loginAs($other)->visit('/pemerintah/dashboard');
            $this->ready($browser);
            $browser->click('[data-saved-list] summary')
                ->waitForTextIn('[data-saved-items]', 'Belum ada tampilan tersimpan.');
            $browser->script('fetch("/pemerintah/dashboard/tampilan/'.$id.'", {headers:{Accept:"application/json"}}).then(r => window.savedStatus = r.status)');
            $browser->waitUntil('window.savedStatus === 404');
        });

        $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $this->fixture['pemerintah']->id]);
    }
}
