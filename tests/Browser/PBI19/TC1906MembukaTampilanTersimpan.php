<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

trait TC1906MembukaTampilanTersimpan
{
    public function test_tc_pbi1906_membuka_tampilan_tersimpan(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update(['kode_referensi' => '32.78.01.1004']);
        $scopes = [
            'Kabupaten' => ['kecamatan', 'Kota Tasikmalaya', null, null],
            'Kecamatan' => ['desa', 'Cihideung', '32.78.01', null],
            'Desa' => ['desa', 'Cihideung', '32.78.01', '32.78.01.1004'],
        ];
        foreach ($scopes as $name => [, , $subdistrict, $village]) {
            $this->fixture['pemerintah']->governmentDashboardViews()->create([
                'name' => $name, 'normalized_name' => strtolower($name), 'year' => 2026,
                'kabupaten' => '3278', 'kecamatan' => $subdistrict, 'desa' => $village, 'kondisi' => 'unknown',
            ]);
        }

        $this->browse(function (Browser $browser) use ($scopes) {
            $map = 'document.querySelector("[data-gov-map]").dataset';
            foreach (['Hanya Terapkan', 'Buka'] as $action) {
                $zooms = [];
                foreach ($scopes as $name => [$level, $heading, $subdistrict, $village]) {
                    $this->open($browser);
                    $browser->waitUntil($map.'.areaLevel === "kabupaten"')
                        ->click('[data-saved-list] summary')->waitFor('[aria-label="'.$action.' '.$name.'"]');
                    $browser->script('window.savedViewDocument = true');
                    $browser->press('[aria-label="'.$action.' '.$name.'"]')
                        ->waitUntil($map.'.areaLevel === "'.$level.'" && Number('.$map.'.zoom) > Number('.$map.'.minZoom)')
                        ->assertScript('window.savedViewDocument === true', $action === 'Hanya Terapkan')
                        ->assertScript('Number('.$map.'.areaPolygonCount) > 0', true)
                        ->assertSelected('#dashboard-year', '2026')
                        ->assertSelected('#dashboard-district', '3278')
                        ->assertSelected('[data-gov-period-form] [name="kecamatan"]', $subdistrict ?? '')
                        ->assertSelected('[data-gov-period-form] [name="desa"]', $village ?? '')
                        ->assertSelected('[data-gov-period-form] [name="kondisi"]', 'unknown')
                        ->assertSee($heading)
                        ->assertSeeIn('[data-gov-metric="submitted"]', '2');
                    $zooms[] = $browser->script('return Number('.$map.'.zoom)')[0];
                    if ($village) {
                        $browser->waitForTextIn('[data-gov-area-detail]', 'Diajukan: 1')
                            ->assertSeeIn('[data-gov-area-detail]', 'Argasari');
                        $this->capture($browser, $action === 'Buka' ? 'TC-19-06-buka-desa' : 'TC-19-06-hanya-terapkan-desa');
                        if ($action === 'Buka') {
                            $browser->script('document.querySelector("[data-gov-map]").scrollIntoView({ block: "center", behavior: "instant" });');
                            $this->capture($browser, 'TC-19-06-peta-dan-detail-desa');
                        }
                    }
                }
                $this->assertGreaterThan($zooms[0], $zooms[1]);
                $this->assertGreaterThanOrEqual($zooms[1], $zooms[2]);
            }
        });
    }
}
