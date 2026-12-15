<?php

namespace Tests\Browser\PBI02;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0204Test */
class TC0204Test extends PBI02TestCase
{
    /**
     * TC-01-04 | Pengecualian: koordinat NULL/teks/parsial/di luar batas diabaikan.
     * Record tetap tersedia dalam daftar; tidak menjadi feature titik pada API.
     */
    public function test_tc_01_04_koordinat_tidak_valid_diabaikan(): void
    {
        $invalid = [];
        foreach ([
            ['Desa Koordinat Null', null, null],
            ['Desa Koordinat Teks', 'bukan-lintang', 'bukan-bujur'],
            ['Desa Koordinat Parsial', '-7.2', null],
            ['Desa Koordinat Di Luar Batas', '91', '181'],
        ] as [$name, $latitude, $longitude]) {
            $invalid[] = DB::table('wilayah')->insertGetId([
                'nama_wilayah' => $name, 'tingkat_wilayah' => 'desa_kelurahan',
                'alamat_deskriptif' => $name.', SUKARESMI, KABUPATEN GARUT, JAWA BARAT',
                'latitude' => $latitude, 'longitude' => $longitude, 'jumlah_kk_terdampak' => 5,
            ]);
        }
        $this->assertDatabaseCount('wilayah', 5);
        $this->browse(function (Browser $browser) use ($invalid) {
            $this->openMap($browser);
            $data = $this->mapData($browser);
            $this->assertSame(5, $data['summary']['total']);
            $this->assertSame(1, $data['summary']['located']);
            $this->assertSame(4, $data['summary']['unlocated']);
            $this->assertCount(1, $data['features']);
            $this->assertSame($this->fixture['id'], $data['features'][0]['record']['id']);
            foreach ($data['list']['data'] as $record) {
                if (in_array($record['id'], $invalid, true)) {
                    $this->assertNull($record['location']);
                    $this->assertNotEmpty($record['location_unavailable_reason']);
                    $browser->assertSeeIn('[data-map-rows] tr[data-id="'.$record['id'].'"]', 'Belum tersedia');
                }
            }
            $browser->assertSeeIn('[data-map-data-status]', '4 lokasi belum tersedia')
                ->assertSeeIn('[data-map-rows]', 'Mekarjaya')
                ->assertCount('[data-map-rows] tr', 5)
                ->assertAttribute('[data-map-panel]', 'data-state', 'ready')
                ->assertMissing('[data-map-data-retry]');
            $this->capture($browser, 'TC-01-04-koordinat-rusak-diabaikan', '[data-map-rows]');
        });
    }
}
