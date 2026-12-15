<?php

namespace Tests\Browser;

use App\Services\Map\Geometry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use RuntimeException;

trait BuildsMapFixture
{
    private function rebuildFixture(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== self::$testDatabase) {
            throw new RuntimeException('Fixture map test hanya boleh memakai database SQLite milik tes ini.');
        }
        Schema::dropIfExists('wilayah');
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable();
            $table->string('nama_wilayah');
            $table->string('tingkat_wilayah');
            $table->text('alamat_deskriptif');
            // TEXT memungkinkan skenario koordinat rusak tanpa bergantung batasan DECIMAL MySQL.
            $table->text('latitude')->nullable();
            $table->text('longitude')->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->integer('jumlah_kk_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
        });

        $collection = json_decode(file_get_contents(public_path('data/map-boundaries/villages-3205.geojson')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($collection['features'] as $feature) {
            if ($feature['properties']['code'] === '32.05.21.2003') {
                $properties = $feature['properties'];
                $point = $this->pointInGeometry($feature['geometry'], json_decode(file_get_contents(public_path('data/jawa-barat.geojson')), true, 512, JSON_THROW_ON_ERROR)['geometry']);
                if ($point === null) break;
                $fixture = $this->insertRegion($properties, $point, 25);

                return $fixture;
            }
        }

        throw new RuntimeException('Batas Mekarjaya, Sukaresmi, Garut tidak ditemukan atau tidak memiliki titik dalam batas.');
    }

    private function insertRegion(array $properties, ?array $point, ?int $families): array
    {
        $districtName = mb_strtoupper($properties['district']);
        if (! preg_match('/^(KABUPATEN|KOTA)\s+/u', $districtName)) {
            $districtName = 'KABUPATEN '.$districtName;
        }
        $address = mb_strtoupper($properties['name']).', '.mb_strtoupper($properties['subdistrict']).', '.$districtName.', JAWA BARAT';
        $id = DB::table('wilayah')->insertGetId([
            'kode_referensi' => $properties['code'], 'nama_wilayah' => $properties['name'],
            'tingkat_wilayah' => 'desa_kelurahan',
            'alamat_deskriptif' => $address,
            'latitude' => $point[1] ?? null, 'longitude' => $point[0] ?? null,
            'kondisi_listrik' => 'belum_berlistrik', 'jumlah_kk_terdampak' => $families,
            'sumber_data' => 'Fixture Dusk map test tahun 2024', 'data_per_tanggal' => '2024-12-31',
        ]);

        return [
            'id' => $id, 'code' => $properties['code'], 'name' => $properties['name'], 'coordinates' => $point,
            'address' => $address,
        ];
    }

    protected function addSampleRegion(string $district, ?int $families, ?array $coordinates = null, bool $withoutCoordinates = false, int $featureOffset = 0): array
    {
        $collection = json_decode(file_get_contents(public_path('data/map-boundaries/villages-'.$district.'.geojson')), true, 512, JSON_THROW_ON_ERROR);
        $province = json_decode(file_get_contents(public_path('data/jawa-barat.geojson')), true, 512, JSON_THROW_ON_ERROR)['geometry'];
        foreach (array_slice($collection['features'], $featureOffset) as $feature) {
            $properties = $feature['properties'];
            if (in_array($properties['code'], array_column($this->extraFixtures, 'code'), true)) continue;
            $point = $withoutCoordinates ? null : ($coordinates ?? $this->pointInGeometry($feature['geometry'], $province));
            if ($point === null && ! $withoutCoordinates) continue;

            $fixture = $this->insertRegion($properties, $point, $families);
            $this->extraFixtures[] = $fixture;

            return $fixture;
        }

        throw new RuntimeException('Tidak dapat membuat fixture lokasi valid untuk kabupaten '.$district.'.');
    }

    private function pointInGeometry(array $geometry, array $province): ?array
    {
        $polygons = match ($geometry['type']) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => $geometry['coordinates'],
            default => [],
        };
        foreach ($polygons as $polygon) {
            $ring = $polygon[0] ?? [];
            if (count($ring) < 4) continue;
            $longitudes = array_column($ring, 0);
            $latitudes = array_column($ring, 1);
            for ($x = 1; $x < 20; $x++) {
                for ($y = 1; $y < 20; $y++) {
                    $point = [
                        min($longitudes) + (max($longitudes) - min($longitudes)) * $x / 20,
                        min($latitudes) + (max($latitudes) - min($latitudes)) * $y / 20,
                    ];
                    if (Geometry::contains($geometry, $point) && Geometry::contains($province, $point)) {
                        return [round($point[0], 7), round($point[1], 7)];
                    }
                }
            }
        }

        return null;
    }
}
