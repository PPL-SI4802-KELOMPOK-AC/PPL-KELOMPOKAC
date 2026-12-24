<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\PBI19TestData;

class TC_PBI19_04_MengubahKonfigurasiDashboardTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_04_mengubah_konfigurasi_dashboard(): void
    {
        // Konfigurasi awal memiliki lima filter; revisi mengosongkan cakupan wilayah dan kondisi.
        $before = PBI19TestData::filters(saved: true);
        $after = ['year' => 2025] + \App\Services\GovernmentDashboardFilters::EMPTY_FILTERS;
        $initialName = $this->demoName('before_update');
        $updatedName = trim((string) getenv('PBI19_GUI_UPDATED_VIEW_NAME')) ?: (self::usesTiDbGui() ? (string) getenv('PBI19_GUI_MARKER').'Hasil terkini' : 'Hasil terkini');
        $this->prepareDemoFixture($before, linkRegion: true);
        if (self::usesTiDbGui()) {
            $view = $this->selectedGuiView('%Pantauan awal%');
            $id = (int) $view->id;
            $initialName = (string) $view->name;
            $before['year'] = (int) $view->year;
            foreach (['kabupaten', 'kecamatan', 'desa', 'kondisi'] as $field) {
                $before[$field] = $view->{$field};
            }
        } else {
            $id = $this->savedView($initialName, $before);
        }

        $this->browse(function (Browser $browser) use ($id, $before, $after, $initialName, $updatedName) {
            $this->openSavedViews($browser);
            $browser->click('[data-saved-list] summary')
                ->waitFor('[aria-label="Ubah '.$initialName.'"]')
                ->press('[aria-label="Ubah '.$initialName.'"]')
                ->waitFor('[data-saved-filters]');

            if ($before['desa'] !== null && $before['desa'] !== '') {
                $browser->waitUntil('!document.querySelector("#gov-saved-village").disabled')
                    ->assertSelected('#gov-saved-village', $before['desa']);
            } else {
                $browser->assertSelected('#gov-saved-village', '');
            }

            $browser->type('#gov-saved-name', $updatedName)
                ->type('#gov-saved-year', (string) $after['year'])
                ->select('#gov-saved-district', '')
                ->select('#gov-saved-condition', '')
                ->pressForChange('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-items]', $updatedName)
                ->assertSeeIn('[data-saved-status]', 'Tampilan diperbarui.');

            $this->assertDatabaseHas('government_dashboard_views', [
                'id' => $id,
                'user_id' => $this->fixture['pemerintah']->id,
                'name' => $updatedName,
                'normalized_name' => mb_convert_case($updatedName, MB_CASE_FOLD, 'UTF-8'),
            ] + $after);

            if (self::usesTiDbGui()) {
                $this->assertDatabaseMissing('government_dashboard_views', ['id' => $id, 'name' => $initialName]);
                $this->reportGuiRecord('updated', $id);
            } else {
                $this->assertDatabaseCount('government_dashboard_views', 1);
            }

            $browser->refresh();
            $this->ready($browser);
            $browser->click('[data-saved-list] summary')
                ->waitForTextIn('[data-saved-items]', $updatedName)
                ->assertDontSeeIn('[data-saved-items]', $initialName)
                ->pressForNavigation('[aria-label="Buka '.$updatedName.'"]')
                ->waitUntil('new URLSearchParams(location.search).get("year") === '.json_encode((string) $after['year']));
            $this->ready($browser);
            $browser->assertSelected('#dashboard-year', (string) $after['year'])
                ->assertSeeIn('[data-gov-period]', 'Tahun '.$after['year'])
                ->assertSeeIn('[data-gov-metric="submitted"]', self::usesTiDbGui() ? (string) $this->expectedSubmitted($after) : '1');
        });
    }
}
