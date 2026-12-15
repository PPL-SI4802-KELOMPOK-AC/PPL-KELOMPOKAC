<?php

namespace Tests\Browser\PBI02;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0203Test */
class TC0203Test extends PBI02TestCase
{
    /** TC-01-03 | Pengecualian: database kosong, peta dasar tetap tersedia. */
    public function test_tc_01_03_database_wilayah_kosong(): void
    {
        DB::table('wilayah')->delete();
        $this->assertDatabaseCount('wilayah', 0);
        $this->browse(function (Browser $browser) {
            $this->openMap($browser);
            $data = $this->mapData($browser);
            $this->assertSame(0, $data['summary']['total']);
            $this->assertSame([], $data['features']);
            $browser->assertSeeIn('[data-map-data-status]', 'Tidak ada wilayah yang sesuai')
                ->assertVisible('[data-map-empty]')
                ->assertSeeIn('[data-map-empty]', 'Peta dasar tetap dapat digunakan')
                ->assertCount('[data-map-rows] tr', 0)
                ->assertCount('.district-area', 27)
                ->assertPresent('.leaflet-control-zoom')
                ->assertAttribute('[data-map-panel]', 'data-state', 'ready')
                ->assertMissing('[data-map-data-retry]');
            $this->capture($browser, 'TC-01-03-database-kosong', '[data-map-empty]');
        });
    }
}
