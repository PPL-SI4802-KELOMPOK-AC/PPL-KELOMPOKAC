<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\PBI19TestData;

class TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_03_melihat_dan_membuka_konfigurasi_tersimpan(): void
    {
        $filters = PBI19TestData::filters();
        $name = $this->demoName('read');
        $this->prepareDemoFixture($filters, linkRegion: true);
        if (self::usesTiDbGui()) {
            $view = $this->selectedGuiView();
            $id = (int) $view->id;
            $name = (string) $view->name;
            $filters['year'] = (int) $view->year;
            foreach (['kabupaten', 'kecamatan', 'desa', 'kondisi'] as $field) {
                $filters[$field] = $view->{$field};
            }
        } else {
            $id = $this->savedView($name, ['year' => $filters['year']]);
        }

        $this->browse(function (Browser $browser) use ($filters, $name, $id) {
            $this->openSavedViews($browser);
            $browser->click('[data-saved-list] summary')
                ->waitForTextIn('[data-saved-items]', $name)
                ->assertSeeIn('[data-saved-items]', 'Tahun '.$filters['year'])
                ->pressForNavigation('[aria-label="Buka '.$name.'"]')
                ->waitUntil('new URLSearchParams(location.search).get("year") === '.json_encode((string) $filters['year']));

            $this->ready($browser);
            $browser->assertSelected('#dashboard-year', (string) $filters['year'])
                ->assertSeeIn('[data-gov-period]', 'Tahun '.$filters['year'])
                ->assertSeeIn('[data-gov-metric="submitted"]', self::usesTiDbGui() ? (string) $this->expectedSubmitted($filters) : '2');
            if (self::usesTiDbGui()) {
                if (! empty($filters['desa'])) {
                    $browser->assertQueryStringHas('desa', $filters['desa'])
                        ->assertSelected('#dashboard-village', $filters['desa']);
                }
                $this->assertDatabaseHas('government_dashboard_views', [
                    'id' => $id,
                    'user_id' => $this->fixture['pemerintah']->id,
                    'name' => $name,
                ]);
                $this->reportGuiRecord('reopened', $id);
            }
            $this->assertDatabaseHas('government_dashboard_views', [
                'id' => $id,
                'user_id' => $this->fixture['pemerintah']->id,
                'name' => $name,
                'year' => $filters['year'],
            ]);
        });
    }
}