<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\PBI19TestData;

class TC_PBI19_02_MenyimpanKonfigurasiDashboardTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi19_02_menyimpan_konfigurasi_dashboard(): void
    {
        // Filter yang diterapkan harus tersimpan meskipun tahun pada formulir filter berubah.
        $filters = PBI19TestData::filters(saved: true);
        $baseName = trim((string) getenv('PBI19_GUI_SAVED_VIEW_NAME')) ?: 'Ulasan Tasikmalaya';
        $name = self::usesTiDbGui() ? (string) getenv('PBI19_GUI_MARKER').$baseName : $baseName;
        $this->prepareDemoFixture($filters, linkRegion: true);
        $this->browse(function (Browser $browser) use ($filters, $name) {
            $this->open($browser);
            $browser->select('kabupaten', $filters['kabupaten'])->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled')
                ->select('kecamatan', $filters['kecamatan'])->select('desa', $filters['desa'])
                ->select('year', (string) $filters['year'])->select('kondisi', $filters['kondisi'])->pressForNavigation('Terapkan');
            $this->ready($browser);
            // Amati request dan response nyata browser tanpa mengganti payload atau hasil API.
            $browser->script(<<<'JS'
                window.pbi19SaveEvidence = null;
                const originalFetch = window.fetch;
                window.fetch = function (input, options) {
                    const result = originalFetch.apply(this, arguments);
                    const url = new URL(input instanceof Request ? input.url : input, location.href);
                    if (url.pathname === '/pemerintah/dashboard/tampilan' && options?.method === 'POST') {
                        const payload = JSON.parse(options.body);
                        result.then(response => response.clone().json().then(body => {
                            window.pbi19SaveEvidence = { payload, status: response.status, data: body.data ?? null };
                        }));
                    }
                    return result;
                };
                JS);
            $unappliedYear = '';
            $browser->assertQueryStringHas('year', (string) $filters['year'])
                ->select('year', $unappliedYear)
                ->assertSelected('year', $unappliedYear)
                ->assertQueryStringHas('year', (string) $filters['year'])
                ->press('Simpan Tampilan')->waitFor('[data-saved-form]')
                ->assertSeeIn('[data-saved-scope]', 'Tahun '.$filters['year'])
                ->assertScript('getComputedStyle(document.querySelector("[data-saved-filters]")).display', 'none')
                ->type('#gov-saved-name', $name)->pressForChange('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-items]', $name)
                ->assertSeeIn('[data-saved-status]', 'Tampilan disimpan.');
            $browser->waitUntil('window.pbi19SaveEvidence !== null');
            $evidence = $browser->script('return window.pbi19SaveEvidence')[0];
            $this->assertSame(201, $evidence['status']);
            $this->assertSame($name, $evidence['payload']['name']);
            foreach ($filters as $field => $value) {
                $this->assertSame((string) $value, $evidence['payload'][$field], 'Payload filter '.$field.' harus menggunakan nilai yang diterapkan.');
                $this->assertSame($value, $evidence['data'][$field], 'Response filter '.$field.' berbeda dari nilai yang diterapkan.');
            }
            $this->assertArrayNotHasKey('user_id', $evidence['payload']);
            $id = $evidence['data']['id'];
            $normalizedName = mb_convert_case($name, MB_CASE_FOLD, 'UTF-8');
            $this->assertDatabaseHas('government_dashboard_views', [
                'id' => $id, 'user_id' => $this->fixture['pemerintah']->id, 'name' => $name, 'normalized_name' => $normalizedName,
            ] + $filters);
            $saved = DB::table('government_dashboard_views')->where('id', $id)->first();
            $this->assertNotEmpty($saved->created_at);
            $this->assertNotEmpty($saved->updated_at);
            fwrite(STDOUT, PHP_EOL.(self::usesTiDbGui() ? 'TC02_TIDB_EVIDENCE ' : 'TC02_SQLITE_EVIDENCE ').json_encode([
                'driver' => DB::connection()->getDriverName(), 'database' => basename(DB::connection()->getDatabaseName()),
                'request' => $evidence['payload'], 'response_status' => $evidence['status'], 'saved' => $saved,
            ], JSON_THROW_ON_ERROR).PHP_EOL);

            $browser->press('Simpan Tampilan')->type('#gov-saved-name', str_replace(' ', '  ', mb_strtolower($name)))
                ->pressForChange('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-error]', 'Nama tampilan sudah digunakan.');
            if (self::usesTiDbGui()) {
                $this->assertSame(1, DB::table('government_dashboard_views')->where('user_id', $this->fixture['pemerintah']->id)->where('normalized_name', $normalizedName)->count());
            } else {
                $this->assertDatabaseCount('government_dashboard_views', 1);
            }
        });
    }
}
