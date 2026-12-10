<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI19_05_MenghapusKonfigurasiDashboardTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_05_menghapus_konfigurasi_dashboard(): void
    {
        $id = $this->savedView('Pantauan lama');
        $this->browse(function (Browser $browser) use ($id) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')->waitFor('[aria-label="Hapus Pantauan lama"]')
                ->press('[aria-label="Hapus Pantauan lama"]')->waitFor('[data-saved-confirm][open]')
                ->press('[data-saved-confirm] [value="cancel"]')
                ->waitUntil('!document.querySelector("[data-saved-confirm]").open')
                ->assertSeeIn('[data-saved-items]', 'Pantauan lama')
                ->press('[aria-label="Hapus Pantauan lama"]')->waitFor('[data-saved-confirm][open]')
                ->pressForChange('[data-saved-confirm] [value="delete"]')
                ->waitForTextIn('[data-saved-items]', 'Belum ada tampilan tersimpan.')
                ->assertSeeIn('[data-saved-status]', 'Tampilan dihapus.');
            $this->assertDatabaseMissing('government_dashboard_views', ['id' => $id]);
            $this->assertDatabaseCount('pengajuan_plts', 4);
            $this->assertDatabaseCount('wilayah', 3);
        });
    }
}
