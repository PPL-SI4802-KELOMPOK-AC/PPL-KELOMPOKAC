<?php

namespace App\Services;

use App\Models\KandidatPrioritas;
use App\Models\PengajuanPlts;
use App\Models\Wilayah;
use App\Services\Map\Geometry;
use App\Services\Pengajuan\LocationCatalog;

class KandidatPrioritasIndikator
{
    public function __construct(private LocationCatalog $locations) {}

    public function forCandidate(KandidatPrioritas $candidate): array
    {
        $region = $candidate->wilayah;
        $administration = $this->administrationFromCatalog($region?->kode_referensi);

        return [
            'wilayah_tersedia' => $region !== null,
            'nama_wilayah' => $region?->nama_wilayah ?? $candidate->nama_wilayah_snapshot,
            'kode_referensi' => $region ? $region->kode_referensi : $candidate->kode_referensi_snapshot,
            'indikator' => $region ? [
                'kabupaten' => $administration['kabupaten'] ?? null,
                'kecamatan' => $administration['kecamatan'] ?? null,
                'koordinat_wilayah' => $this->coordinates($region),
                'kondisi_listrik' => $region->kondisi_listrik,
                'kondisi_listrik_label' => config('wilayah.kondisi_listrik')[$region->kondisi_listrik] ?? $region->kondisi_listrik,
                'jumlah_kk_terdampak' => $region->jumlah_kk_terdampak,
                'jumlah_warga_terdampak' => $region->jumlah_warga_terdampak,
                'sumber_data' => $region->sumber_data,
                'data_per_tanggal' => $region->data_per_tanggal,
                ...$this->submissionCounts($region->getKey()),
                'kk_terlayani' => null,
                'persentase_realisasi' => null,
                'plts_selesai' => null,
            ] : null,
        ];
    }

    private function coordinates(Wilayah $region): ?array
    {
        $code = $region->kode_referensi;
        if ($region->tingkat_wilayah !== 'desa_kelurahan' || $code === null
            || ! preg_match('/^32\.\d{2}\.\d{2}\.\d{4}$/D', $code)
            || ! is_numeric($region->latitude) || ! is_numeric($region->longitude)) {
            return null;
        }

        $latitude = (float) $region->latitude;
        $longitude = (float) $region->longitude;
        if (! is_finite($latitude) || ! is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        $district = str_replace('.', '', substr($code, 0, 5));
        $path = public_path("data/map-boundaries/villages-{$district}.geojson");
        $features = is_readable($path) ? (json_decode(file_get_contents($path), true)['features'] ?? []) : [];
        $geometry = collect($features)->firstWhere('properties.code', $code)['geometry'] ?? null;
        if (! in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
            || ! Geometry::contains($geometry, [$longitude, $latitude])) {
            return null;
        }

        return ['latitude' => (string) $region->latitude, 'longitude' => (string) $region->longitude];
    }

    private function administrationFromCatalog(?string $code): ?array
    {
        if ($code === null || ! preg_match('/^(32)\.(\d{2})\.\d{2}\.\d{4}$/D', $code, $parts)) {
            return null;
        }

        $district = $parts[1].$parts[2];
        foreach ($this->locations->villages($district) as $village) {
            if ($village['code'] === $code) {
                return [
                    'kabupaten' => $this->locations->districts()[$district],
                    'kecamatan' => $village['subdistrict'],
                ];
            }
        }

        return null;
    }

    private function submissionCounts(int|string $region): array
    {
        $statuses = GovernmentDashboard::STATUSES;
        $counts = array_fill_keys(array_keys($statuses), 0);
        $invalidCount = 0;
        $groups = PengajuanPlts::query()
            ->where('wilayah_id', $region)
            ->selectRaw('status_terkini, COUNT(*) AS jumlah')
            ->groupBy('status_terkini')
            ->get();

        foreach ($groups as $group) {
            $status = $group->status_terkini;
            if ($status === 'draft') {
                continue;
            }
            if ($status !== null && isset($counts[$status])) {
                $counts[$status] = (int) $group->jumlah;
            } else {
                $invalidCount += (int) $group->jumlah;
            }
        }

        return [
            'pengajuan_per_status' => collect($statuses)->map(fn (string $label, string $status) => [
                'status' => $status,
                'label' => $label,
                'jumlah' => $counts[$status],
            ])->values()->all(),
            'jumlah_pengajuan' => array_sum($counts),
            'jumlah_pengajuan_status_tidak_valid' => $invalidCount,
        ];
    }
}
