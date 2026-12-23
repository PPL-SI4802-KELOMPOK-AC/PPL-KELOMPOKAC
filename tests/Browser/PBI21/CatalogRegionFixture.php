<?php

namespace Tests\Browser\PBI21;

use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// Shared by the two electrification suites. No dependency on test execution order.
trait CatalogRegionFixture
{
    private array $newRegionIds = [];

    private function createCatalogRegion(?string $excludeDistrict = null): object
    {
        $catalog = app(LocationCatalog::class);
        $districts = $catalog->districts();
        $keys = array_keys($districts);
        shuffle($keys);
        $used = DB::table('wilayah')->whereNotNull('kode_referensi')->pluck('kode_referensi')->flip();
        // Leave one empty district for TC-22-07 when one is still available.
        $occupied = $used->keys()->map(fn ($code) => str_replace('.', '', substr((string) $code, 0, 5)))->all();
        $empty = array_diff($keys, $occupied);
        $reserved = $empty ? reset($empty) : null;

        foreach ($keys as $key) {
            if ($key === $reserved || (string) $key === $excludeDistrict) continue;
            $villages = $catalog->villages((string) $key);
            shuffle($villages);
            foreach ($villages as $village) {
                if ($used->has($village['code'])) continue;
                $address = implode(', ', [$village['name'], $village['subdistrict'], $districts[$key], 'Jawa Barat']);
                $data = [
                    'kode_referensi' => $village['code'],
                    'nama_wilayah' => mb_strtoupper($village['name']),
                    'alamat_deskriptif' => mb_strtoupper($address),
                    'tingkat_wilayah' => 'desa_kelurahan',
                    'jumlah_kk_terdampak' => 0,
                    'sumber_data' => $this->runMarker,
                ];
                $id = DB::table('wilayah')->insertGetId($data);
                $this->newRegionIds[] = $id;

                return (object) (['id' => $id, 'district' => (string) $key] + $data);
            }
        }

        throw new RuntimeException('Tidak ada kode desa Jawa Barat yang masih tersedia untuk skenario ini.');
    }

    private function removeUnusedCatalogRegions(): void
    {
        foreach ($this->newRegionIds as $id) {
            if (DB::table('pengajuan_plts')->where('wilayah_id', $id)->exists()
                || DB::table('progres_elektrifikasi')->where('wilayah_id', $id)->exists()) {
                continue;
            }
            DB::table('wilayah')->where('id', $id)->where('sumber_data', $this->runMarker)->delete();
        }
    }
}
