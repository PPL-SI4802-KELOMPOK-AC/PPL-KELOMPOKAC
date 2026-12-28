<?php

namespace App\Services;

use App\Services\Map\CachedGeometry;
use App\Services\Map\MapData;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DashboardRegions
{
    public function __construct(private LocationCatalog $catalog) {}

    public function masterRegions(?array $regionCodes, ?string $condition): Builder
    {
        $regions = DB::table('wilayah as w');
        if ($regionCodes !== null) {
            $regions->whereIn('w.kode_referensi', $regionCodes);
        }
        if ($condition === 'unknown') {
            $regions->whereNull('w.kondisi_listrik');
        } elseif ($condition !== null) {
            $regions->where('w.kondisi_listrik', $condition);
        }

        return $regions;
    }

    private function hasElectricityNeed(?int $kk, ?string $condition): bool
    {
        return ($kk !== null && $kk > 0) || in_array($condition,
            ['belum_berlistrik', 'akses_terbatas', 'ada_kk_belum_berlistrik'], true);
    }

    public function polygonAreas(?array $regionCodes, ?string $condition): array
    {
        $matching = $regionCodes !== null || $condition !== null
            ? array_fill_keys($this->masterRegions($regionCodes, $condition)->pluck('w.id')->all(), true)
            : null;
        $areas = $eligibleCodesById = $catalogByDistrict = [];
        foreach ($this->masterRegions(null, null)->where('w.kode_referensi', 'like', '32.%')
            ->select(['w.id', 'w.kode_referensi', 'w.jumlah_kk_terdampak', 'w.kondisi_listrik'])->orderBy('w.id')->cursor() as $region) {
            $code = $region->kode_referensi;
            $district = substr($code, 0, 2).substr($code, 3, 2);
            $catalogByDistrict[$district] ??= array_fill_keys(array_column($this->catalog->villages($district), 'code'), true);
            if (! isset($catalogByDistrict[$district][$code])) {
                continue;
            }
            if ($matching !== null && ! isset($matching[$region->id])) {
                $areas[$code] ??= 'outside';

                continue;
            }
            $eligibleCodesById[$region->id] = $code;
            if (isset($areas[$code]) && $areas[$code] !== 'outside') {
                continue;
            }
            $kk = $this->regionHouseholds($region);
            $areas[$code] = $this->hasElectricityNeed($kk, $region->kondisi_listrik) ? 'unserved' : 'needs_data';
        }

        return [$areas, $eligibleCodesById];
    }

    private function isRegionCodeEligible(string $code, bool $scoped, array &$catalogCodesByDistrict): bool
    {
        if (! preg_match('/^(32)\.(\d{2})\.\d{2}\.\d{4}$/D', $code, $parts)) {
            return false;
        }
        if (! $scoped) {
            return true;
        }
        $district = $parts[1].$parts[2];
        $catalogCodesByDistrict[$district] ??= array_fill_keys(array_column($this->catalog->villages($district), 'code'), true);

        return isset($catalogCodesByDistrict[$district][$code]);
    }

    public function regionSummary(Builder $regions, ?array $regionCodes, ?string $condition): array
    {
        $scoped = $regionCodes !== null || $condition !== null;
        $geometry = app(MapData::class)->boundary()['geometry'];
        $coordinates = new CachedGeometry(Cache::store('file'), $geometry);
        $features = [];
        $matchingIds = [];
        $catalogCodesByDistrict = [];
        $regionCount = $unlocated = $unserved = $needsData = $unknownTarget = $excluded = 0;
        $target = 0;
        // Cursor selects only map/indicator fields; never serialize users, applications or full master records.
        foreach ($regions->select(['w.id', 'w.kode_referensi', 'w.nama_wilayah', 'w.alamat_deskriptif',
            'w.latitude', 'w.longitude', 'w.jumlah_kk_terdampak', 'w.kondisi_listrik'])->orderBy('w.id')->cursor() as $region) {
            $point = $coordinates->point($region->latitude, $region->longitude);
            $isJabar = $point !== null || $regionCodes !== null
                || preg_match('/(?:^|,)\s*JAWA BARAT\s*$/iu', $region->alamat_deskriptif);
            $isJabar = $isJabar || $this->isRegionCodeEligible((string) $region->kode_referensi, $scoped, $catalogCodesByDistrict);
            if (! $isJabar) {
                $excluded++;

                continue;
            }
            $regionCount++;
            if ($scoped) {
                $matchingIds[] = (int) $region->id;
            }
            $kk = $this->regionHouseholds($region);
            if ($kk === null) {
                $unknownTarget++;
            } else {
                $target += $kk;
            }
            $hasNeed = $this->hasElectricityNeed($kk, $region->kondisi_listrik);
            if ($hasNeed) {
                $unserved++;
            } else {
                $needsData++;
            }
            if ($point === null) {
                $unlocated++;

                continue;
            }
            $features[] = $this->feature($region, $point, $hasNeed);
        }
        $coordinates->save();

        return compact('features', 'matchingIds', 'regionCount', 'unlocated', 'unserved',
            'needsData', 'unknownTarget', 'excluded', 'target');
    }

    private function regionHouseholds(object $region): ?int
    {
        return $region->jumlah_kk_terdampak === null ? null : (int) $region->jumlah_kk_terdampak;
    }

    private function feature(object $region, array $point, bool $hasNeed): array
    {
        return ['type' => 'Feature', 'id' => $region->id,
            'geometry' => ['type' => 'Point', 'coordinates' => $point],
            'properties' => ['name' => $region->nama_wilayah, 'target_kk' => $this->regionHouseholds($region),
                'category' => $hasNeed ? 'unserved' : 'needs_data']];
    }
}
