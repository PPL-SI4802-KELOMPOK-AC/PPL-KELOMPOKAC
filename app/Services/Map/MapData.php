<?php

namespace App\Services\Map;

use App\Models\Wilayah;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class MapData
{
    public function boundary(): array
    {
        $path = config('map.boundary_path');
        if (! is_readable($path)) {
            throw new RuntimeException('Aset batas Jawa Barat belum tersedia.');
        }

        return Cache::remember('map-boundary:'.hash_file('sha256', $path), now()->addDay(), function () use ($path) {
            return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        });
    }

    public function response(array $filters): array
    {
        $started = hrtime(true);
        $cacheHit = false;
        $snapshot = MapSnapshotCache::remember(fn () => $this->buildSnapshot(), $cacheHit);
        $snapshotMs = (hrtime(true) - $started) / 1e6;
        $districts = $snapshot['districts'];
        $excluded = $snapshot['excluded'];
        [$records, $periods] = $this->filterRecords($snapshot, $filters);
        $groupStarted = hrtime(true);
        $located = array_values(array_filter($records, fn ($r) => $r['location'] !== null));
        uasort($districts, fn ($a, $b) => strcmp($a['name'], $b['name']));
        sort($periods);
        $total = count($records);
        $page = min(max(1, (int) ($filters['page'] ?? 1)), max(1, (int) ceil($total / 15)));
        $features = (new MapClusters)->features($located, (int) ($filters['zoom'] ?? 8), $filters['bbox'] ?? null);

        $groupMs = (hrtime(true) - $groupStarted) / 1e6;
        $areasStarted = hrtime(true);
        $areas = app(MapAreas::class)->response($records, $filters['kabupaten'] ?? null);
        $areasMs = (hrtime(true) - $areasStarted) / 1e6;
        if (app()->environment('local')) {
            logger()->debug('Cache data peta', [
                'snapshot_cache_hit' => $cacheHit,
                'snapshot_ms' => round($snapshotMs, 2),
                'group_and_cluster_ms' => round($groupMs, 2),
                'areas_ms' => round($areasMs, 2),
                'rows_matched' => count($records),
            ]);
        }

        return [
            'summary' => [
                'total' => $total, 'located' => count($located), 'unlocated' => $total - count($located),
                'has_unserved' => count(array_filter($records, fn ($r) => $r['category'] === 'has_unserved')),
                'no_unserved' => count(array_filter($records, fn ($r) => $r['category'] === 'no_unserved')),
                'unavailable' => count(array_filter($records, fn ($r) => $r['category'] === 'unavailable')),
                'affected_kk' => count(array_filter($records, fn ($r) => $r['electricity']['unserved_families'] !== null))
                    ? array_sum(array_column(array_column($records, 'electricity'), 'unserved_families')) : null,
            ],
            'data' => ['source' => 'Database aplikasi', 'periods' => array_values($periods),
                'outside_or_unknown_province' => $excluded, 'unavailable_fields' => ['pln_families']],
            'kabupaten' => array_values($districts),
            'areas' => $areas,
            'features' => $features,
            'list' => ['data' => array_slice($records, ($page - 1) * 15, 15), 'total' => $total, 'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / 15)), 'per_page' => 15],
        ];
    }

    private function buildSnapshot(): array
    {
        $measure = app()->environment('local');
        $started = hrtime(true);
        $boundary = $this->boundary();
        $boundaryMs = (hrtime(true) - $started) / 1e6;
        $bodyMs = $coordinatesMs = 0;
        $rowsRead = 0;
        if (! isset($boundary['geometry']) || ! in_array($boundary['geometry']['type'], ['Polygon', 'MultiPolygon'], true)) {
            throw new RuntimeException('Geometri batas Jawa Barat tidak valid.');
        }
        $coordinateCache = new CachedGeometry(Cache::store('file'), $boundary['geometry']);
        $districts = [];
        $records = [];
        $excluded = 0;
        // Hanya atribut referensi publik. Identitas pembuat dan kredensial tidak diserialisasi.
        $loopStarted = hrtime(true);
        foreach (Wilayah::query()->select(['id', 'kode_referensi', 'nama_wilayah', 'alamat_deskriptif',
            'latitude', 'longitude', 'kondisi_listrik', 'jumlah_kk_terdampak', 'sumber_data', 'data_per_tanggal'])->orderBy('nama_wilayah')->orderBy('id')->cursor() as $region) {
            $rowStarted = $measure ? hrtime(true) : 0;
            $rowsRead++;
            try {
                $mapRegion = new MapRegion($region);
                $administration = $mapRegion->administration();
                $coordinatesStarted = $measure ? hrtime(true) : 0;
                $point = $coordinateCache->point($region->latitude, $region->longitude);
                if ($measure) $coordinatesMs += (hrtime(true) - $coordinatesStarted) / 1e6;
                $validCode = (bool) preg_match('/^32\.\d{2}\.\d{2}\.\d{4}$/', (string) $region->kode_referensi);
                if (! $validCode && ! $point && $administration['province_name'] !== 'JAWA BARAT') {
                    $excluded++;
                    continue;
                }
                if ($administration['district_code'] && $administration['district_name']) {
                    $districts[$administration['district_code']] = ['code' => $administration['district_code'], 'name' => $administration['district_name']];
                }
                $records[] = $mapRegion->toRecord($administration, $point);
            } finally {
                if ($measure) $bodyMs += (hrtime(true) - $rowStarted) / 1e6;
            }
        }
        $coordinateCache->save();
        $loopMs = (hrtime(true) - $loopStarted) / 1e6;
        if ($measure) {
            logger()->debug('Pembuatan cache data peta', [
                'boundary_ms' => round($boundaryMs, 2),
                'read_and_hydrate_ms' => round(max(0, $loopMs - $bodyMs), 2),
                'row_processing_ms' => round($bodyMs, 2),
                'coordinates_ms' => round($coordinatesMs, 2),
                'rows_read' => $rowsRead,
            ]);
        }
        return compact('records', 'districts', 'excluded');
    }

    private function filterRecords(array $snapshot, array $filters): array
    {
        $records = $periods = [];
        foreach ($snapshot['records'] as $record) {
            if (($filters['q'] ?? '') !== '' && mb_stripos($record['name'].' '.$record['address'], $filters['q']) === false) {
                continue;
            }
            if (! empty($filters['kabupaten']) && $record['administration']['district_code'] !== $filters['kabupaten']) {
                continue;
            }
            if (! $this->matchesConditionAndLocation($record, $filters)) {
                continue;
            }
            $records[] = $record;
            $year = $record['electricity']['year'];
            if ($year !== null) $periods[$year] = $year;
        }

        return [$records, $periods];
    }

    private function matchesConditionAndLocation(array $record, array $filters): bool
    {
        $condition = $filters['condition'] ?? 'all';
        if ($condition !== 'all' && $record['category'] !== $condition) {
            return false;
        }
        $location = $filters['location'] ?? 'all';
        if (($location === 'available' && ! $record['location']) || ($location === 'missing' && $record['location'])) {
            return false;
        }

        return true;
    }
}
