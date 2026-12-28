<?php

namespace Tests\Browser\PBI02;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC01_04Test extends PBI02TestCase
{
    /**
     * TC-01-04 | Pengecualian: koordinat NULL/teks/parsial/di luar batas diabaikan.
     * Record tetap tersedia dalam daftar; tidak menjadi feature titik pada API.
     */
    public function test_tc_01_04_koordinat_tidak_valid_diabaikan(): void
    {
        $invalid = $this->insertInvalidRegions();
        $this->assertDatabaseCount('wilayah', 5);
        $this->browse(function (Browser $browser) use ($invalid) {
            $this->openMap($browser);
            $data = $this->mapData($browser);
            $this->assertOnlyMekarjayaLocated($data, count($invalid));
            $this->assertUnlocatedRows($browser, $data['list']['data'], $invalid);
            $browser->assertSeeIn('[data-map-data-status]', '4 lokasi belum tersedia');
            $browser->assertSeeIn('[data-map-rows]', 'Mekarjaya');
            $browser->assertCount('[data-map-rows] tr', 5);
            $browser->assertAttribute('[data-map-panel]', 'data-state', 'ready');
            $browser->assertMissing('[data-map-data-retry]');
            $this->capture($browser, 'TC-01-04-koordinat-rusak-diabaikan');
        });
    }

    private function insertInvalidRegions(): array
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

        return $invalid;
    }

    private function assertUnlocatedRows(Browser $browser, array $rows, array $invalid): void
    {
        $byId = array_column($rows, null, 'id');
        foreach ($invalid as $id) {
            $this->assertArrayHasKey($id, $byId);
            $this->assertNull($byId[$id]['location']);
            $this->assertNotEmpty($byId[$id]['location_unavailable_reason']);
            $browser->assertSeeIn('[data-map-rows] tr[data-id="'.$id.'"]', 'Belum tersedia');
        }
    }
}
