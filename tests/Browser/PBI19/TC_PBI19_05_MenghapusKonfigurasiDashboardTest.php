<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Illuminate\Support\Facades\DB;
use Tests\DuskTestCase;

class TC_PBI19_05_MenghapusKonfigurasiDashboardTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_05_menghapus_konfigurasi_dashboard(): void
    {
        $view = $this->selectedGuiView();
        $id = (int) $view->id;
        $name = (string) $view->name;
        $this->browse(function (Browser $browser) use ($id, $name) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')->waitFor('[aria-label="Buka '.$name.'"]');
            $browser->waitFor('[aria-label="Hapus '.$name.'"]')
                ->press('[aria-label="Hapus '.$name.'"]')->waitFor('[data-saved-confirm][open]')
                ->press('[data-saved-confirm] [value="cancel"]')
                ->waitUntil('!document.querySelector("[data-saved-confirm]").open')
                ->assertSeeIn('[data-saved-items]', $name);
            $this->assertDatabaseHas('government_dashboard_views', ['id' => $id, 'user_id' => $this->fixture['pemerintah']->id]);
            $browser->press('[aria-label="Hapus '.$name.'"]')->waitFor('[data-saved-confirm][open]')
                ->pressForChange('[data-saved-confirm] [value="delete"]');
            $browser->waitUntil('!document.querySelector('.json_encode('[aria-label="Hapus '.$name.'"]').')');
            $browser->assertSeeIn('[data-saved-status]', 'Tampilan dihapus.');
            $this->assertDatabaseMissing('government_dashboard_views', ['id' => $id]);
            $this->reportGuiRecord('deleted', $id);
        });
    }
}
