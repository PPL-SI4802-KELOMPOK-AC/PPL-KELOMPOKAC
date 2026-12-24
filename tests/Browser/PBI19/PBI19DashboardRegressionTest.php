<?php

namespace Tests\Browser\PBI19;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** Regression coverage kept outside the five presentation cases. */
class PBI19DashboardRegressionTest extends DuskTestCase
{
    use PBI19TestCase;

    public function test_tc_pbi1901_melihat_dashboard(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->logout()->visit('/login');
            $browser->type('email', 'pemerintah@pbi19.example.test')->type('password', 'password-khusus-uji');
            $browser->pressForNavigation('Masuk')->waitForLocation('/pemerintah/dashboard', 15);
            $this->ready($browser);
            $browser->assertScript('Boolean(document.querySelector(\'script[type="module"][src*="/build/assets/"]\'))', true)
                ->assertScript('Boolean(document.querySelector(\'script[src*="/@vite/client"]\'))', false);
            $browser->assertPresent('#sidebar')->assertSee('Petugas ESDM Uji');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $browser->assertSeeIn('[data-gov-metric="mapped"]', '2');
            $browser->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');
            $browser->assertSeeIn('[data-gov-metric="completed_plts"]', '1');
            $browser->assertSeeIn('[data-gov-help="completed_plts"]', 'Pengajuan berstatus Selesai');
            $browser->assertCount('.gov-bar', 6);
            $browser->assertCount('[data-gov-status-rows] tr', 6);
            $browser->assertAttribute('#sidebar a[aria-current]', 'href', url('/pemerintah/dashboard'));
            $data = $this->dashboardData($browser);
            $this->assertSame(3, array_sum(array_column($data['statuses'], 'count')));
            $this->assertSame(40, $data['metrics']['target_kk']);
            $this->assertSame(1, $data['follow_up']['unlocated']);
            $browser->mouseover('.gov-bar')->assertSeeIn('[data-gov-chart-focus]', 'Diajukan: 1 pengajuan');
            $this->capture($browser, 'TC-19-01-dashboard-desktop');
        });
    }

    public function test_tc_pbi1902_menggunakan_filter_dashboard(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update([
            'kode_referensi' => '32.78.01.1004', 'kondisi_listrik' => 'akses_terbatas',
        ]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $defaultSummary = 'Semua periode • Semua kabupaten/kota • Semua kecamatan • Semua desa/kelurahan • Semua kondisi listrik';
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.pbi19DashboardRequests = 0;
                window.fetch = (url, options) => {
                    if (new URL(url, location.origin).pathname !== '/pemerintah/dashboard/data') return originalFetch(url, options);
                    window.pbi19DashboardRequests++;
                    return new Promise(resolve => { window.pbi19ResumeDashboard = resolve; }).then(() => originalFetch(url, options));
                };
                JS);
            $browser->assertSeeIn('.gov-filter-panel', 'Filter Dashboard')
                ->assertScript('getComputedStyle(document.querySelector(".gov-filter-fields")).gridTemplateColumns.split(" ").length', 5);
            $browser->assertDisabled('#dashboard-subdistrict')->assertDisabled('#dashboard-village');
            $browser->select('kabupaten', '3278')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $browser->select('kecamatan', '32.78.01')
                ->select('desa', '32.78.01.1004')
                ->select('year', '2026')
                ->select('kondisi', 'akses_terbatas');
            $browser->assertVisible('[data-gov-draft-status][data-pending]')->assertQueryStringMissing('kabupaten');
            $browser->assertSeeIn('[data-gov-applied-summary]', $defaultSummary);
            $browser->assertSeeIn('[data-gov-area]', 'Jawa Barat');
            $browser->assertSeeIn('[data-gov-period]', 'Semua periode');
            $browser->assertSeeIn('[data-gov-chart-total]', '3');
            $browser->assertCount('[data-gov-village] option', 3)->assertScript('window.pbi19DashboardRequests', 0);

            $browser->press('Terapkan')->waitUntil('typeof window.pbi19ResumeDashboard === "function"');
            $browser->assertVisible('.gov-loading-spinner')->assertAttribute('[data-gov-results]', 'aria-busy', 'true');
            $browser->assertSeeIn('[data-gov-area]', 'Kota Tasikmalaya › Kecamatan Cihideung › Argasari');
            $browser->assertSeeIn('[data-gov-period]', 'Tahun 2026');
            $browser->assertSeeIn('[data-gov-chart-total]', '—');
            $browser->assertCount('[data-gov-village] option', 1);
            $browser->script('window.pbi19ResumeDashboard();');
            $this->ready($browser);
            $browser->assertQueryStringHas('desa', '32.78.01.1004')->assertQueryStringHas('year', '2026');
            $browser->assertSeeIn('[data-gov-applied-summary]', 'Tahun 2026 • Kota Tasikmalaya • Kecamatan Cihideung • Argasari • Akses listrik terbatas');
            $browser->assertSeeIn('[data-gov-map-scope]', 'Argasari');
            $browser->assertMissing('[data-gov-draft-status][data-pending]');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2');
            $browser->assertSeeIn('[data-gov-metric="mapped"]', '1');
            $browser->assertSeeIn('[data-gov-chart-total]', '2');
            $browser->assertSeeIn('[data-gov-follow="waiting"]', '1');
            $browser->assertCount('[data-gov-village] option', 2)
                ->assertSeeIn('[data-gov-help="served_kk"]', 'Sasaran: 25 KK');
            $this->capture($browser, 'filter-aktif-laptop');

            $browser->refresh();
            $this->ready($browser);
            $browser->assertSelected('kecamatan', '32.78.01');
            $browser->assertSelected('desa', '32.78.01.1004');
            $browser->assertSelected('kondisi', 'akses_terbatas');
            $browser->assertSelected('year', '2026');
            $browser->select('kecamatan', '32.78.02')
                ->assertSelected('desa', '')
                ->assertNotPresent('#dashboard-village option[value="32.78.01.1004"]');
            $browser->select('kabupaten', '3279')
                ->assertDisabled('#dashboard-village')
                ->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled');
            $browser->assertSeeIn('[data-gov-area]', 'Argasari')->assertSeeIn('[data-gov-chart-total]', '2');
            $browser->assertSelected('kecamatan', '')->assertSelected('desa', '');
            $browser->press('Terapkan');
            $this->ready($browser);
            $browser->assertQueryStringMissing('desa')->assertQueryStringMissing('kecamatan');
            $browser->assertVisible('[data-gov-empty]');
            $browser->assertSeeIn('[data-gov-chart-total]', '0');
            $browser->assertSeeIn('[data-gov-empty]', 'Tidak ada hasil untuk filter aktif');
            $browser->assertSeeIn('[data-gov-applied-summary]', 'Kota Banjar • Semua kecamatan • Semua desa/kelurahan');
            $browser->assertCount('[data-gov-village] option', 1)
                ->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');

            $browser->press('Reset');
            $this->ready($browser);
            $browser->assertQueryStringMissing('year');
            $browser->assertQueryStringMissing('kabupaten');
            $browser->assertQueryStringMissing('kondisi');
            $browser->assertSelected('year', '');
            $browser->assertSelected('kabupaten', '');
            $browser->assertSelected('kondisi', '');
            $browser->assertDisabled('#dashboard-subdistrict')->assertDisabled('#dashboard-village');
            $browser->assertSeeIn('[data-gov-period]', 'Semua periode');
            $browser->assertSeeIn('[data-gov-area]', 'Jawa Barat');
            $browser->assertSeeIn('[data-gov-applied-summary]', $defaultSummary);
            $browser->assertMissing('[data-gov-empty]');
            $browser->assertSeeIn('[data-gov-chart-total]', '3');
            $browser->assertCount('[data-gov-village] option', 3);
            $browser->assertSeeIn('[data-gov-follow="waiting"]', '1');
            $browser->assertSeeIn('[data-gov-help="served_kk"]', 'Sasaran: 40 KK');

            $browser->visit('/pemerintah/dashboard?kabupaten=3299');
            $browser->assertSee('Kabupaten/kota tidak tersedia di katalog wilayah.')
                ->assertAttribute('[data-government-dashboard]', 'data-state', 'error');
        });
    }

    public function test_tc_pbi1904_validasi_filter_tidak_valid(): void
    {
        $this->fixture['pemerintah']->governmentDashboardViews()->create([
            'name' => 'Wilayah lama', 'normalized_name' => 'wilayah lama', 'kabupaten' => '3299',
        ]);
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script(<<<'JS'
                window.invalidSavedView = null;
                fetch('/pemerintah/dashboard/tampilan', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('[data-saved-form] [name=_token]').value,
                    },
                    body: JSON.stringify({ name: 'Hierarki salah', kabupaten: '3279', kecamatan: '32.78.01', desa: '32.78.01.1004' }),
                }).then(async response => window.invalidSavedView = [response.status, Object.keys((await response.json()).errors ?? {})]);
                JS);
            $browser->waitUntil('window.invalidSavedView !== null');
            $browser->assertScript('window.invalidSavedView[0]', 422)
                ->assertScript('window.invalidSavedView[1].includes("kecamatan")', true);
            $this->assertDatabaseMissing('government_dashboard_views', ['name' => 'Hierarki salah']);
            $browser->click('[data-saved-list] summary')->waitFor('[aria-label="Buka Wilayah lama"]');
            $browser->press('[aria-label="Buka Wilayah lama"]')
                ->waitForTextIn('[data-saved-warning]', 'Konfigurasi tersimpan sudah kedaluwarsa.');
            $browser->assertSelected('#gov-saved-district', '3299')->assertQueryStringMissing('kabupaten');
            $this->assertDatabaseHas('government_dashboard_views', ['name' => 'Wilayah lama', 'kabupaten' => '3299']);
            $browser
                ->select('#gov-saved-district', '')->pressForChange('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-status]', 'Tampilan diperbarui.');
            $this->assertDatabaseHas('government_dashboard_views', ['normalized_name' => 'wilayah lama', 'kabupaten' => null]);
        });
    }

    public function test_tc_pbi1905_melihat_daftar_tampilan_tersimpan(): void
    {
        $this->savedView('Pantauan saya', ['year' => 2026]);
        $this->savedView('Pantauan petugas lain', owner: $this->secondGovernmentUser());

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->click('[data-saved-list] summary')->waitForTextIn('[data-saved-items]', 'Pantauan saya');
            $browser->assertSeeIn('[data-saved-items]', 'Tahun 2026');
            $browser->assertDontSeeIn('[data-saved-items]', 'Pantauan petugas lain');
            $browser->assertCount('[data-saved-items] > li', 1);
        });
    }

    public function test_membuka_tampilan_tersimpan_dan_memfokuskan_peta(): void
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
                    $browser->waitUntil($map.'.areaLevel === "kabupaten"');
                    $browser->click('[data-saved-list] summary')->waitFor('[aria-label="'.$action.' '.$name.'"]');
                    $browser->script('window.savedViewDocument = true');
                    $browser->press('[aria-label="'.$action.' '.$name.'"]')
                        ->waitUntil($map.'.areaLevel === "'.$level.'" && Number('.$map.'.zoom) > Number('.$map.'.minZoom)');
                    $browser->assertScript('window.savedViewDocument === true', $action === 'Hanya Terapkan')
                        ->assertScript('Number('.$map.'.areaPolygonCount) > 0', true);
                    $browser->assertSelected('#dashboard-year', '2026');
                    $browser->assertSelected('#dashboard-district', '3278');
                    $browser->assertSelected('[data-gov-period-form] [name="kecamatan"]', $subdistrict ?? '');
                    $browser->assertSelected('[data-gov-period-form] [name="desa"]', $village ?? '');
                    $browser->assertSelected('[data-gov-period-form] [name="kondisi"]', 'unknown');
                    $browser->assertSee($heading)->assertSeeIn('[data-gov-metric="submitted"]', '2');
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

    public function test_tc_pbi1907_memastikan_indikator_menggunakan_data_terbaru(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '?year=2026');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2');
            $browser->press('Simpan Tampilan')->type('#gov-saved-name', 'Pantauan aktual');
            $browser->pressForChange('[data-saved-form] [type=submit]')->waitFor('[aria-label="Buka Pantauan aktual"]');

            $submission = DB::table('pengajuan_plts')->insertGetId([
                'wilayah_id' => $this->fixture['region'], 'status_terkini' => 'diajukan',
                'status_diperbarui_pada' => '2026-11-02 00:00:00',
            ]);
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $submission, 'jenis_tindakan' => 'pengajuan_baru',
                'status_baru' => 'diajukan', 'created_at' => '2026-11-02 00:00:00',
            ]);

            $browser->press('[aria-label="Buka Pantauan aktual"]')->waitForTextIn('[data-gov-metric="submitted"]', '3');
            $browser->assertSelected('#dashboard-year', '2026');
            $browser->assertSeeIn('[data-gov-chart-total]', '3');
            $browser->assertSeeIn('[data-gov-follow="waiting"]', '2');
        });
    }

    public function test_tc_pbi1911a_menampilkan_nilai_indikator_nol(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '?kabupaten=3279');
            $browser->press('Simpan Tampilan')->type('#gov-saved-name', 'Kabupaten tanpa data');
            $browser->pressForChange('[data-saved-form] [type=submit]')
                ->waitFor('[aria-label="Buka Kabupaten tanpa data"]');
            $this->assertDatabaseHas('government_dashboard_views', [
                'name' => 'Kabupaten tanpa data', 'kabupaten' => '3279', 'year' => null,
                'kecamatan' => null, 'desa' => null, 'kondisi' => null,
            ]);
            $browser->press('Reset');
            $this->ready($browser);
            $browser->press('[aria-label="Buka Kabupaten tanpa data"]')
                ->waitUntil('new URLSearchParams(location.search).get("kabupaten") === "3279"');
            $this->ready($browser);
            $browser->assertSelected('#dashboard-district', '3279');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '0')
                ->assertSeeIn('[data-gov-metric="completed_plts"]', '0')->assertVisible('[data-gov-empty]');
        });
    }

    public function test_tc_pbi1911b_menampilkan_data_tidak_tersedia(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $browser->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');
            $browser->assertSeeIn('[data-gov-metric="completed_plts"]', '1');
            $metrics = $this->dashboardData($browser)['metrics'];
            $this->assertNull($metrics['served_kk']);
            $this->assertSame(1, $metrics['completed_plts']);
        });
    }

    public function test_tc_19_02_akses_pengunjung_dan_role_lain_ditolak(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->logout();
            $browser->visit('/pemerintah/dashboard');
            $browser->assertPathIs('/login');
            foreach (['masyarakat', 'admin'] as $role) {
                $browser->loginAs($this->fixture[$role]);
                $browser->visit('/pemerintah/dashboard');
                $browser->assertSee('403');
                $browser->script('window.pbi19Forbidden = null; fetch("/pemerintah/dashboard/data", {headers:{Accept:"application/json"}}).then(r=>window.pbi19Forbidden=r.status)');
                $browser->waitUntil('window.pbi19Forbidden !== null')->assertScript('window.pbi19Forbidden', 403);
            }
            $this->capture($browser, 'TC-19-02-akses-ditolak');
        });
    }

    public function test_tc_19_03_filter_tahun_dan_data_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->select('year', '2026')->click('[data-gov-period-form] button');
            $this->ready($browser);
            $browser->assertSeeIn('[data-gov-period]', 'Tahun 2026');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2');
            $browser->assertSeeIn('[data-gov-metric="mapped"]', '1');
            $this->assertSame(25, $this->dashboardData($browser)['metrics']['target_kk']);
            $browser->select('year', '2025')->click('[data-gov-period-form] button');
            $this->ready($browser);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '1')->assertSeeIn('[data-gov-metric="mapped"]', '0');
            $browser->visit('/pemerintah/dashboard?year=2024');
            $this->ready($browser);
            $browser->assertVisible('[data-gov-empty]');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '0');
            $browser->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia');
            $browser->assertCount('.gov-bar', 6);
            $this->capture($browser, 'TC-19-03-keadaan-kosong');
        });
    }

    public function test_tc_19_04_duplikasi_progres_tidak_mengarang_realisasi_atau_plts(): void
    {
        foreach ([10, 20, 20] as $number) {
            DB::table('progres_elektrifikasi')->insert([
                'wilayah_id' => $this->fixture['region'], 'pengajuan_id' => null, 'dicatat_oleh' => $this->fixture['pemerintah']->id,
                'status' => 'final', 'tahap_progres' => 'selesai',
                'catatan_progres' => "$number KK kumulatif pada teks bebas", 'tanggal_progres' => '2026-11-02',
            ]);
        }
        $this->browse(function (Browser $browser) {
            $this->open($browser, '?year=2026');
            $data = $this->dashboardData($browser);
            $this->assertSame(2, $data['metrics']['submitted']);
            $this->assertSame(1, $data['metrics']['mapped']);
            $this->assertSame(25, $data['metrics']['target_kk']);
            $this->assertNull($data['metrics']['served_kk']);
            $this->assertSame(0, $data['metrics']['completed_plts']);
            $browser->assertSeeIn('[data-gov-metric="completed_plts"]', '0');
            $browser->assertSeeIn('[data-gov-help="served_kk"]', 'Sasaran: 25 KK');
            $this->capture($browser, 'TC-19-04-sumber-realisasi-belum-tersedia');
        });
    }

    public function test_tc_19_05_koordinat_rusak_dan_pilih_penanda(): void
    {
        foreach ([null, 'salah', '91', '0'] as $latitude) {
            DB::table('wilayah')->insert([
                'nama_wilayah' => 'Desa Koordinat Rusak', 'alamat_deskriptif' => 'Kabupaten Bandung, Jawa Barat',
                'latitude' => $latitude, 'longitude' => '0', 'jumlah_kk_terdampak' => 1,
            ]);
        }
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $data = $this->dashboardData($browser);
            $this->assertSame(2, $data['metrics']['mapped']);
            $this->assertSame(5, $data['follow_up']['unlocated']);
            $browser->click('.gov-map-list summary');
            $browser->select('#gov-village', (string) $this->fixture['region']);
            $browser->waitFor('.leaflet-popup-content');
            $browser->assertSeeIn('[data-gov-selected]', 'Mekarjaya');
            $browser->assertSeeIn('.leaflet-popup-content', 'KK sasaran: 25');
            $this->capture($browser, 'TC-19-05-pilih-wilayah');
        });
    }

    public function test_tc_19_06_gagal_data_dan_coba_lagi(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('document.querySelector("[data-government-dashboard]").dataset.url="/_pbi19-data-fail"');
            $browser->click('[data-gov-period-form] button');
            $browser->waitUntil('document.querySelector("[data-government-dashboard]").dataset.state === "error"');
            $browser->assertVisible('[data-gov-retry]');
            $browser->assertSeeIn('[data-gov-status]', 'Data dashboard belum dapat dimuat');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '—');
            $browser->assertSeeIn('[data-gov-help="served_kk"]', 'Data sasaran belum dapat dimuat.');
            $this->capture($browser, 'TC-19-06-data-gagal');
            $browser->script('document.querySelector("[data-government-dashboard]").dataset.url="/pemerintah/dashboard/data"');
            $browser->click('[data-gov-retry]');
            $this->ready($browser);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3')->assertMissing('[data-gov-retry]');
        });
    }

    public function test_tc_19_07_gagal_tile_tetap_menampilkan_data_dan_dapat_pulih(): void
    {
        $this->browse(function (Browser $browser) {
            $cdp = new ChromeDevToolsDriver($browser->driver);
            $cdp->execute('Network.enable');
            $cdp->execute('Network.setBlockedURLs', ['urls' => ['*/_pbi19-tiles/*']]);
            try {
                $this->open($browser);
                $browser->waitForTextIn('[data-gov-tile-status]', 'Sebagian peta dasar gagal dimuat', 15);
                $browser->assertVisible('[data-gov-tile-retry]');
                $browser->assertSeeIn('[data-gov-metric="submitted"]', '3');
                $this->capture($browser, 'TC-19-07-tile-gagal');
                $cdp->execute('Network.setBlockedURLs', ['urls' => []]);
                $browser->click('[data-gov-tile-retry]')->waitForTextIn('[data-gov-tile-status]', 'Peta dasar siap', 15);
                $browser->assertMissing('[data-gov-tile-retry]');
                $browser->waitFor('.leaflet-tile-loaded');
                $browser->assertScript('document.querySelector(".leaflet-tile-loaded").naturalWidth', 256);
            } finally {
                $cdp->execute('Network.setBlockedURLs', ['urls' => []]);
            }
        });
    }

    public function test_tc_19_08_navigasi_laporan_dan_tampilan_seluler(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->assertAttribute('[data-gov-report]', 'href', route('pemerintah.laporan.index'));
            $browser->assertDisabled('[data-gov-examination]');
            $browser->assertSee('Halaman pemeriksaan pengajuan belum tersedia');
            $browser->assertScript('getComputedStyle(document.querySelector(".gov-metrics")).gridTemplateColumns.split(" ").length', 4);
            $browser->assertScript(<<<'JS'
                    ['.gov-intro', '.gov-metrics', '.gov-filter-panel', '.gov-map-panel', '[data-gov-saved-views]']
                        .map(selector => document.querySelector(selector).getBoundingClientRect().top)
                        .every((top, index, tops) => index === 0 || top > tops[index - 1])
                    JS, true);
            $browser->assertPresent('.gov-filter-panel [data-saved-create]');
            $cdp = new ChromeDevToolsDriver($browser->driver);
            try {
                $cdp->execute('Emulation.setDeviceMetricsOverride', ['width' => 820, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => true]);
                $browser->waitUntil('document.documentElement.clientWidth === 820')
                    ->assertScript('getComputedStyle(document.querySelector(".gov-metrics")).gridTemplateColumns.split(" ").length', 2);
                $cdp->execute('Emulation.setDeviceMetricsOverride', ['width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true]);
                $browser->waitUntil('document.documentElement.clientWidth === 390');
                $browser->assertScript('document.documentElement.scrollWidth <= 390', true);
                $browser->assertScript('getComputedStyle(document.querySelector(".gov-metrics")).gridTemplateColumns.split(" ").length', 1);
                $browser->assertScript('document.querySelector("[data-gov-map] .leaflet-control-zoom-in").offsetWidth', 44);
                $browser->assertScript('getComputedStyle(document.querySelector(".gov-filter-fields")).gridTemplateColumns.split(" ").length', 2);
                $browser->assertScript('document.querySelector(".gov-filter-actions button").offsetTop === document.querySelector("[data-gov-reset]").offsetTop', true);
                $browser->assertVisible('[data-drawer-open]');
                $browser->click('[data-drawer-open]')->waitFor('#sidebar a[aria-current]');
                $browser->click('#sidebar [data-drawer-close]');
                $browser->waitUntil('!document.body.classList.contains("drawer-is-open")');
                $browser->assertSee('Gambaran layanan elektrifikasi');
                $this->capture($browser, 'TC-19-08-dashboard-seluler');

                $cdp->execute('Emulation.setDeviceMetricsOverride', ['width' => 320, 'height' => 720, 'deviceScaleFactor' => 1, 'mobile' => true]);
                $browser->waitUntil('document.documentElement.clientWidth === 320');
                $browser->assertScript('document.documentElement.scrollWidth <= 320', true);
                $browser->assertScript('document.querySelector(".gov-filter-actions button").offsetTop === document.querySelector("[data-gov-reset]").offsetTop', true);
            } finally {
                $cdp->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }

    public function test_navigasi_peta_dashboard_bertahan_setelah_filter_resize_dan_pemulihan_halaman(): void
    {
        $this->browse(function (Browser $browser) {
            $cdp = new ChromeDevToolsDriver($browser->driver);
            $hook = $cdp->execute('Page.addScriptToEvaluateOnNewDocument', ['source' => <<<'JS'
                const fetchNormally = window.fetch.bind(window);
                window.fetch = (url, options) => {
                    if (new URL(url, location.origin).pathname !== '/data/jawa-barat.geojson') return fetchNormally(url, options);
                    return new Promise(resolve => { window.releaseMapBoundary = resolve; }).then(() => fetchNormally(url, options));
                };
                JS]);
            try {
                $this->open($browser);
            } finally {
                $cdp->execute('Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $hook['identifier']]);
            }
            $scale = 'Number(document.querySelector("[data-gov-map]").dataset.zoom)';
            $floor = 'Number(document.querySelector("[data-gov-map]").dataset.minZoom)';
            $browser->assertScript($scale.' === '.$floor, true)
                ->assertAttribute('.leaflet-control-zoom-out', 'aria-disabled', 'true');
            $browser->script('window.initialScale = '.$scale.';');
            $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' === window.initialScale + 0.25');
            $browser->script('window.beforeBoundaryScale = '.$scale.'; window.releaseMapBoundary();');
            $browser->waitForTextIn('[data-gov-tile-status]', 'Peta dasar siap', 15);
            $browser->assertScript($scale.' === window.beforeBoundaryScale', true);
            $browser->assertPresent('.leaflet-government-province-mask-pane path');
            $browser->assertAttribute('.leaflet-government-province-mask-pane path', 'fill-rule', 'evenodd');
            $browser->click('.leaflet-control-zoom-out')->waitUntil($scale.' === window.beforeBoundaryScale - 0.25');
            $browser->script('window.initialScale = '.$scale.';');

            // A wheel event is ignored until the map receives focus.
            $wheel = <<<'JS'
                const element = document.querySelector('[data-gov-map]');
                const bounds = element.getBoundingClientRect();
                element.dispatchEvent(new WheelEvent('wheel', {
                    bubbles: true, cancelable: true, deltaY: -120,
                    clientX: bounds.left + bounds.width / 2, clientY: bounds.top + bounds.height / 2,
                }));
                JS;
            $browser->script('document.querySelector("button[data-gov-map-home]").focus(); '.$wheel);
            $browser->pause(200)->assertScript($scale.' === window.initialScale', true);
            $browser->script('document.querySelector("[data-gov-map]").focus(); '.$wheel);
            $browser->waitUntil($scale.' === window.initialScale + 0.25');
            $browser->script('window.filteredScale = '.$scale.';');

            $browser->select('year', '2026')->press('Terapkan');
            $this->ready($browser);
            $browser->assertScript($scale.' === window.filteredScale', true);
            $browser->select('kabupaten', '3278');
            $browser->press('Terapkan');
            $this->ready($browser);
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kecamatan"');
            $browser->assertScript($scale.' === window.filteredScale', true);
            $browser->press('Reset');
            $this->ready($browser);
            $browser->assertScript($scale.' === window.filteredScale', true);

            for ($step = 1; $step <= 4; $step++) {
                $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' === window.filteredScale + '.($step / 4));
            }
            $pane = 'document.querySelector(".leaflet-map-pane").style.transform';
            $browser->script('window.beforePan = '.$pane.'; document.querySelector("[data-gov-map]").focus();');
            $cdp->execute('Input.dispatchKeyEvent', ['type' => 'keyDown', 'key' => 'ArrowRight', 'code' => 'ArrowRight', 'windowsVirtualKeyCode' => 39]);
            $cdp->execute('Input.dispatchKeyEvent', ['type' => 'keyUp', 'key' => 'ArrowRight', 'code' => 'ArrowRight', 'windowsVirtualKeyCode' => 39]);
            $browser->waitUntil($pane.' !== window.beforePan');
            $browser->script(<<<'JS'
                const element = document.querySelector('[data-gov-map]');
                element.focus();
                const end = element.getBoundingClientRect();
                window.beforeDrag = element.dataset.center;
                const down = new MouseEvent('mousedown', { bubbles: true, button: 0, clientX: end.x + end.width / 2, clientY: end.y + end.height / 2 });
                Object.defineProperty(down, 'which', { value: 1 });
                element.dispatchEvent(down);
                element.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, buttons: 1, clientX: end.x - 3000, clientY: end.y + 3000 }));
                element.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0, clientX: end.x - 3000, clientY: end.y + 3000 }));
                JS);
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.center !== window.beforeDrag')
                ->assertScript(<<<'JS'
                (() => {
                    const [lat, lng] = document.querySelector('[data-gov-map]').dataset.center.split(',').map(Number);
                    return lat >= -7.92 && lat <= -5.81 && lng >= 106.24 && lng <= 109.02;
                })()
                JS, true);

            $browser->resize(1160, 850);
            $browser->script('window.dispatchEvent(new PageTransitionEvent("pagehide", {persisted:true})); window.dispatchEvent(new PageTransitionEvent("pageshow", {persisted:true})); window.restoredScale = '.$scale.';');
            $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' !== window.restoredScale');
            $browser->press('Lihat Jawa Barat');
            $browser->script('window.homeScale = '.$scale.';');
            $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' !== window.homeScale');
            $browser->press('Lihat Jawa Barat')->waitUntil($scale.' === window.homeScale');
            $browser->assertScript($scale.' === '.$floor, true);
            $browser->assertScript(<<<'JS'
                (() => {
                    const [lat, lng] = document.querySelector('[data-gov-map]').dataset.center.split(',').map(Number);
                    return Math.abs(lat + 6.868) < 0.025 && Math.abs(lng - 107.629) < 0.025;
                })()
                JS, true);

            $browser->visit('/')->back();
            $this->ready($browser);
            $browser->script('window.backScale = '.$scale.';');
            $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' !== window.backScale');
            $browser->visit('/');
            $browser->visit('/pemerintah/dashboard');
            $browser->back();
            $browser->forward();
            $this->ready($browser);
            $browser->script('window.forwardScale = '.$scale.';');
            $browser->click('.leaflet-control-zoom-in')->waitUntil($scale.' !== window.forwardScale');
        });
    }

    public function test_dashboard_refreshes_open_polygon_on_poll_visibility_and_restored_page(): void
    {
        $code = '32.78.01.1004';
        $addSubmission = $this->submissionFactory($code);

        $this->browse(function (Browser $browser) use ($code, $addSubmission) {
            $cdp = new ChromeDevToolsDriver($browser->driver);
            $hook = $cdp->execute('Page.addScriptToEvaluateOnNewDocument', ['source' => <<<'JS'
                const timers = new Map();
                const test = window.pollTest = { started: 0, details: 0, active: 0, maxActive: 0, queries: [], strokes: [] };
                const set = window.setTimeout.bind(window), clear = window.clearTimeout.bind(window);
                let timerId = 0;
                window.setTimeout = (callback, delay, ...args) => {
                    if (delay !== 30000) return set(callback, delay, ...args);
                    timers.set(--timerId, () => callback(...args));
                    return timerId;
                };
                window.clearTimeout = id => timers.delete(id) || clear(id);
                test.tick = () => {
                    for (const [id, callback] of [...timers]) {
                        timers.delete(id);
                        callback();
                    }
                };
                test.timerCount = () => timers.size;
                test.visibility = state => {
                    Object.defineProperty(document, 'visibilityState', { configurable: true, value: state });
                    document.dispatchEvent(new Event('visibilitychange'));
                };
                const fetchNormally = window.fetch.bind(window);
                window.fetch = async (url, options) => {
                    const parsed = new URL(url, location.origin);
                    if (parsed.pathname === '/pemerintah/dashboard/wilayah') test.details++;
                    if (test.holdStatus && parsed.searchParams.has('status_pengajuan')) {
                        test.statusSignal = options.signal;
                        await new Promise(resolve => { test.releaseStatus = resolve; });
                    }
                    if (parsed.pathname !== '/pemerintah/dashboard/data') return fetchNormally(url, options);
                    test.started++;
                    test.queries.push(parsed.search);
                    test.maxActive = Math.max(test.maxActive, ++test.active);
                    try {
                        if (test.hold) await new Promise(resolve => { test.release = resolve; });
                        return await fetchNormally(url, options);
                    } finally {
                        test.active--;
                    }
                };
                const stroke = CanvasRenderingContext2D.prototype.stroke;
                CanvasRenderingContext2D.prototype.stroke = function (...args) {
                    if (this.canvas.closest('[data-gov-map]') && this.getLineDash().join(',') === '5,4') {
                        test.strokes.push(this.fillStyle);
                    }
                    return stroke.apply(this, args);
                };
                JS]);
            try {
                $query = '?year=2026&kabupaten=3278&kecamatan=32.78.01&desa='.$code.'&kondisi=akses_terbatas';
                $this->open($browser, $query);
                $browser->waitForTextIn('[data-gov-area-detail]', '0 pengajuan terhubung');
                $browser->assertScript('pollTest.timerCount()', 1);
                $browser->assertScript('pollTest.strokes.length', 0);
                $browser->script('pollTest.initialZoom = document.querySelector("[data-gov-map]").dataset.zoom;');
                $browser->click('.leaflet-control-zoom-in')
                    ->waitUntil('document.querySelector("[data-gov-map]").dataset.zoom !== pollTest.initialZoom');
                $browser->script(<<<'JS'
                    const mapElement = document.querySelector('[data-gov-map]');
                    pollTest.viewport = [mapElement.dataset.zoom, mapElement.dataset.center].join('|');
                    pollTest.pane = document.querySelector('.leaflet-overlay-pane canvas');
                    JS);

                $first = $addSubmission([-7.326, 108.1975]);
                $browser->script('pollTest.hold = true; pollTest.tick();');
                $browser->waitUntil('typeof pollTest.release === "function"')
                    ->assertSeeIn('[data-gov-area-detail]', '0 pengajuan terhubung');
                $browser->script('pollTest.tick(); pollTest.tick();');
                $browser->assertScript('pollTest.started', 2)->assertScript('pollTest.maxActive', 1);
                $browser->script('pollTest.hold = false; pollTest.release();');
                $browser->waitForTextIn('[data-gov-area-detail]', '1 pengajuan terhubung');
                $browser->waitUntil('pollTest.strokes.includes("#ec9d06")');
                $browser->assertScript('pollTest.pane === document.querySelector(".leaflet-overlay-pane canvas")', true);
                $browser->assertScript('Array.from(["zoom","center"], key => document.querySelector("[data-gov-map]").dataset[key]).join("|") === pollTest.viewport', true);
                $browser->assertSelected('#dashboard-year', '2026');
                $browser->assertSelected('#dashboard-condition', 'akses_terbatas');
                $browser->assertScript('document.querySelectorAll(".gov-submission-marker").length', 1);
                $browser->script('pollTest.detailBeforeClick = pollTest.details;');
                $browser->click('.gov-submission-marker')->waitForTextIn('.gov-submission-popup', 'ID pengajuan: '.$first);
                $browser->assertSeeIn('.gov-submission-popup', 'PENGAJUAN PLTS');
                $browser->assertSeeIn('.gov-submission-popup', 'Argasari');
                $browser->assertSeeIn('.gov-submission-popup', 'Tanggal pengajuan: 01/06/2026');
                $browser->assertSeeIn('.gov-submission-popup', 'Status: Diajukan');
                $browser->assertScript('pollTest.detailBeforeClick === pollTest.details', true);
                $browser->assertMissing('.gov-submission-records');
                $browser->press('Diajukan: 1')->waitForTextIn('.gov-submission-records', 'ID pengajuan: '.$first);
                $browser->assertSeeIn('.gov-submission-records', 'Argasari · Cihideung · Kota Tasikmalaya');
                $browser->assertDontSeeIn('.gov-submission-records', 'Alamat privat');

                $browser->script('pollTest.visibility("hidden"); pollTest.tick();');
                $browser->assertScript('pollTest.timerCount()', 0)->assertScript('pollTest.started', 2);
                $second = $addSubmission([-7.326, 108.1975]);
                $browser->script('pollTest.visibility("visible");');
                $browser->waitForTextIn('[data-gov-area-detail]', '2 pengajuan terhubung');
                $browser->waitForTextIn('.gov-submission-records', 'ID pengajuan: '.$second);
                $browser->assertScript('pollTest.started', 3);
                $browser->assertScript('pollTest.timerCount()', 1);
                $browser->assertScript('document.querySelectorAll(".gov-submission-marker").length', 1);
                $browser->assertSeeIn('.gov-submission-marker', '2');
                $browser->assertSeeIn('.gov-submission-popup', 'ID pengajuan: '.$first);
                $browser->click('details[data-submission-id="'.$second.'"] summary');
                $browser->assertSeeIn('details[data-submission-id="'.$second.'"]', 'Status: Diajukan');

                $browser->script('window.dispatchEvent(new PageTransitionEvent("pagehide", {persisted:true})); pollTest.visibility("hidden");');
                $addSubmission([-7.3255, 108.1985]);
                $browser->script(<<<'JS'
                    pollTest.visibility('visible');
                    window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted:true}));
                    document.dispatchEvent(new Event('visibilitychange'));
                    JS);
                $browser->waitForTextIn('[data-gov-area-detail]', '3 pengajuan terhubung');
                $browser->assertScript('pollTest.started', 4);
                $browser->assertScript('pollTest.maxActive', 1);
                $browser->assertScript('document.querySelectorAll(".gov-submission-marker").length', 2);
                $browser->assertVisible('details[data-submission-id="'.$second.'"][open]');
                $browser->assertScript('pollTest.queries.every(query => query === pollTest.queries[0])', true);
                $browser->assertScript('Array.from(["zoom","center"], key => document.querySelector("[data-gov-map]").dataset[key]).join("|") === pollTest.viewport', true);
                $browser->press('Kembali ke ringkasan status')->waitForTextIn('[data-gov-area-detail]', 'Diajukan: 3');
                $browser->assertMissing('.gov-submission-records');

                $browser->visit('/');
                $addSubmission();
                $browser->back()->waitForTextIn('[data-gov-area-detail]', '4 pengajuan terhubung');
                $browser->assertSelected('#dashboard-condition', 'akses_terbatas');
                $browser->visit('/');
                $browser->visit('/pemerintah/dashboard'.$query);
                $browser->waitForTextIn('[data-gov-area-detail]', '4 pengajuan terhubung');
                $browser->back();
                $withoutLocation = $addSubmission();
                $browser->forward()->waitForTextIn('[data-gov-area-detail]', '5 pengajuan terhubung');
                $browser->press('Diajukan: 5')->waitForTextIn('.gov-submission-records', 'ID pengajuan: '.$withoutLocation);
                $browser->assertSeeIn('.gov-submission-records', 'Lokasi: Belum tersedia');
                $browser->resize(390, 850);
                $browser->assertScript(<<<'JS'
                    (() => {
                        const panel = document.querySelector('[data-gov-area-detail]');
                        return panel.scrollWidth <= panel.clientWidth;
                    })()
                    JS, true);
                $browser->resize(1440, 1050);
                $browser->select('#dashboard-year', '2025');
                $browser->press('Terapkan')->waitForTextIn('[data-gov-area-detail]', '0 pengajuan terhubung');
                $browser->assertMissing('.gov-submission-marker');
                $browser->select('#dashboard-year', '2026');
                $browser->select('#dashboard-condition', 'sudah_berlistrik');
                $browser->press('Terapkan')->waitForTextIn('[data-gov-area-detail]', 'Tidak cocok dengan filter aktif');
                $browser->assertMissing('.gov-submission-marker');
                $browser->select('#dashboard-condition', 'akses_terbatas');
                $browser->press('Terapkan')->waitForTextIn('[data-gov-area-detail]', '5 pengajuan terhubung');
                $browser->waitFor('.gov-submission-marker');
                $browser->script('pollTest.holdStatus = true;');
                $browser->press('Diajukan: 5')->waitUntil('typeof pollTest.releaseStatus === "function"');
                $browser->type('#gov-area-search', 'Cilembang');
                $browser->select('[data-gov-area-options]', '32.78.01.1003');
                $browser->waitForTextIn('[data-gov-area-detail]', 'Master wilayah belum tersedia');
                $browser->assertScript('pollTest.statusSignal.aborted', true);
                $browser->assertMissing('.gov-submission-marker');
                $browser->script('pollTest.holdStatus = false; pollTest.releaseStatus();');
                $browser->assertMissing('.gov-submission-records');
                $browser->type('#gov-area-search', 'Argasari');
                $browser->select('[data-gov-area-options]', $code)->waitFor('.gov-submission-marker');
                $browser->press('Kembali satu tingkat');
                $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kecamatan"');
                $browser->assertMissing('.gov-submission-marker');
            } finally {
                $cdp->execute('Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $hook['identifier']]);
            }
        });
    }

    public function test_peta_poligon_memulihkan_cakupan_dan_detail_sesuai_filter(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update([
            'kode_referensi' => '32.78.01.1004', 'kondisi_listrik' => 'akses_terbatas',
        ]);
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script(<<<'JS'
                window.submissionOutlines = [];
                window.submissionPolygon = null;
                const originalResetStyle = window.L.GeoJSON.prototype.resetStyle;
                window.L.GeoJSON.prototype.resetStyle = function (layer) {
                    if (layer?.feature?.properties?.code === '32.78.01.1004') {
                        window.submissionPolygon = layer;
                    }
                    return originalResetStyle.call(this, layer);
                };
                const originalStroke = CanvasRenderingContext2D.prototype.stroke;
                CanvasRenderingContext2D.prototype.stroke = function (...args) {
                    if (this.canvas.closest('[data-gov-map]') && this.getLineDash().join(',') === '5,4') {
                        window.submissionOutlines.push(this.fillStyle);
                    }
                    return originalStroke.apply(this, args);
                };
                JS);
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kabupaten"');
            $browser->assertSeeIn('.gov-legend', 'Master wilayah belum tersedia');
            $browser->assertSeeIn('.gov-legend', 'Tidak cocok dengan filter aktif');
            $browser->assertSeeIn('.gov-legend', 'Ada pengajuan terhubung pada periode aktif');
            $browser->select('[data-gov-area-options]', '3278');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kecamatan"');
            $browser->select('[data-gov-area-options]', '32.78.01');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "desa"');
            $browser->select('[data-gov-area-options]', '32.78.01.1004');
            $browser->waitForTextIn('[data-gov-area-detail]', 'Pengajuan terkait');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Akses listrik terbatas');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Data master terkini');
            $browser->assertSeeIn('[data-gov-area-detail]', '2 dari 2 kolom terisi');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Diajukan: 1');
            $browser->waitUntil('window.submissionOutlines.includes("#ec9d06")');
            $browser->assertScript('window.submissionPolygon.options.weight', 3);
            $browser->assertScript('window.submissionPolygon.options.color', '#0d3f5b');
            $browser->script(<<<'JS'
                window.submissionOutlines = [];
                window.submissionPolygon.fire('mouseover');
                window.submissionPolygon.fire('mouseout');
                JS);
            $browser->waitUntil('window.submissionOutlines.includes("#ec9d06")');
            $browser->assertScript('window.submissionPolygon.options.dashArray', '5 4');
            $browser->assertScript('window.submissionPolygon.options.weight', 3);
            $browser->press('Kembali satu tingkat');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kecamatan"');
            $browser->press('Lihat Jawa Barat');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kabupaten"');
            $browser->type('#gov-area-search', 'Argasari');
            $browser->select('[data-gov-area-options]', '32.78.01.1004');
            $browser->waitForTextIn('[data-gov-area-detail]', 'Progres elektrifikasi');
            $browser->assertDontSeeIn('[data-gov-area-detail]', 'Indikator belum tersedia');
            $browser->select('year', '2025')->press('Terapkan');
            $this->ready($browser);
            $browser->waitForTextIn('[data-gov-area-detail]', '0 pengajuan terhubung');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Akses listrik terbatas');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Belum ada catatan progres');
            $browser->script('window.submissionOutlines = [];');
            $browser->press('Kembali satu tingkat');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kecamatan"');
            $browser->select('[data-gov-area-options]', '32.78.01.1004');
            $browser->waitForTextIn('[data-gov-area-detail]', '0 pengajuan terhubung');
            $browser->assertScript('window.submissionPolygon.options.dashArray', null);
            $browser->assertScript('window.submissionOutlines.length', 0);
            $browser->select('kondisi', 'sudah_berlistrik')->press('Terapkan');
            $this->ready($browser);
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "desa"')
                ->waitForTextIn('[data-gov-area-detail]', 'Tidak cocok dengan filter aktif');
            $browser->type('#gov-area-search', 'Cilembang');
            $browser->select('[data-gov-area-options]', '32.78.01.1003');
            $browser->waitForTextIn('[data-gov-area-detail]', 'Master wilayah belum tersedia');
            $browser->assertSeeIn('[data-gov-area-detail]', 'Data wilayah dan aktivitas: Belum tersedia');
        });
    }

    public function test_zoom_cepat_tetap_di_peta_tanpa_memuat_ulang_data_atau_mengubah_layout(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kabupaten"');
            $browser->assertNotChecked('[data-gov-area-points]');
            $browser->select('[data-gov-area-options]', '3205');
            $browser->waitUntil('Number(document.querySelector("[data-gov-map]").dataset.areaPolygonCount) === 442');
            $browser->script(<<<'JS'
                window.mapFetches = 0;
                const fetchOriginal = window.fetch.bind(window);
                window.fetch = (...args) => {
                    window.mapFetches++;
                    return fetchOriginal(...args);
                };
                window.measureDashboard = () => ['#sidebar', '[data-gov-period-form]', '.gov-intro h1', '[data-gov-area-detail]', '.gov-legend', '.leaflet-control-zoom'].map(selector => {
                    const box = document.querySelector(selector).getBoundingClientRect();
                    return [box.x, box.y, box.width, box.height];
                }).concat(window.innerWidth, window.devicePixelRatio, window.scrollY);
                window.zoomBefore = Number(document.querySelector('[data-gov-map]').dataset.zoom);
                window.beforeLayout = JSON.stringify(window.measureDashboard());
                for (let step = 0; step < 3; step++) document.querySelector('.leaflet-control-zoom-in').click();
                JS);
            $zoom = 'Number(document.querySelector("[data-gov-map]").dataset.zoom)';
            $browser->waitUntil($zoom.' === window.zoomBefore + 0.75');
            $browser->assertScript('window.mapFetches', 0);
            $browser->assertScript('JSON.stringify(window.measureDashboard()) === window.beforeLayout', true);
            $browser->script(<<<'JS'
                const map = document.querySelector('[data-gov-map]');
                const event = new WheelEvent('wheel', { bubbles:true, cancelable:true, ctrlKey:true, deltaY:-120 });
                window.mapWheelConsumed = !map.dispatchEvent(event);
                for (let step = 0; step < 3; step++) document.querySelector('.leaflet-control-zoom-out').click();
                JS);
            $browser->waitUntil($zoom.' === window.zoomBefore');
            $browser->assertScript('window.mapWheelConsumed', true);
            $browser->assertScript('window.mapFetches', 0);
            $browser->press('Lihat Jawa Barat');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kabupaten"');
            $browser->type('#gov-area-search', 'Argasari');
            $browser->select('[data-gov-area-options]', '32.78.01.1004');
            $browser->waitForTextIn('[data-gov-area-detail]', 'Master wilayah belum tersedia');
            $browser->script(<<<'JS'
                window.zoomBefore = Number(document.querySelector('[data-gov-map]').dataset.zoom);
                window.detailBefore = document.querySelector('[data-gov-area-detail]').textContent;
                window.mapFetches = 0;
                document.querySelector('.leaflet-control-zoom-in').click();
                document.querySelector('.leaflet-control-zoom-in').click();
                JS);
            $browser->waitUntil($zoom.' === window.zoomBefore + 0.5');
            $browser->assertScript('window.mapFetches', 0);
            $browser->assertScript('document.querySelector("[data-gov-area-detail]").textContent === window.detailBefore', true);
        });
    }

    public function test_saved_views_explain_missing_storage_without_breaking_dashboard(): void
    {
        Schema::drop('government_dashboard_views');
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $message = 'Penyimpanan tampilan belum tersedia karena tabel database belum disiapkan.';
            $browser->press('Simpan Tampilan');
            $browser->type('#gov-saved-name', 'Bandung');
            $browser->pressForChange('[data-saved-form] [type=submit]')->waitForTextIn('[data-saved-error]', $message);
            $browser->assertDontSeeIn('[data-saved-error]', 'SQLSTATE');
            $browser->press('[data-saved-cancel]');
            $browser->click('[data-saved-list] summary')->waitForTextIn('[data-saved-items]', $message);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3');
            $browser->waitUntil('document.querySelector("[data-gov-map]").dataset.areaLevel === "kabupaten"');
        });
    }

    private function capture(Browser $browser, string $name): void
    {
        $pause = getenv('DUSK_STEP_PAUSE');
        $browser->pause($pause === false ? 2000 : max(0, (int) $pause))->screenshot('PBI19-'.$name);
    }

    private function submissionFactory(string $code): \Closure
    {
        $region = DB::table('wilayah')->insertGetId([
            'kode_referensi' => $code, 'nama_wilayah' => 'Argasari', 'alamat_deskriptif' => 'Argasari, Jawa Barat',
            'jumlah_kk_terdampak' => 5, 'kondisi_listrik' => 'akses_terbatas',
        ]);
        return static function (?array $point = null) use ($region): string {
            $id = DB::table('pengajuan_plts')->insertGetId([
                'wilayah_id' => $region, 'status_terkini' => 'diajukan', 'status_diperbarui_pada' => '2026-06-01 00:00:00',
            ]);
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $id, 'jenis_tindakan' => 'pengajuan_baru', 'status_baru' => 'diajukan',
                'created_at' => '2026-06-01 00:00:00',
            ]);
            if ($point !== null) {
                DB::table('lokasi_pengajuan')->insert([
                    'pengajuan_id' => $id, 'latitude' => $point[0], 'longitude' => $point[1],
                    'alamat_deskriptif' => 'Alamat privat, Argasari, Cihideung, Kota Tasikmalaya, Jawa Barat',
                ]);
            }

            return (string) $id;
        };
    }
}
