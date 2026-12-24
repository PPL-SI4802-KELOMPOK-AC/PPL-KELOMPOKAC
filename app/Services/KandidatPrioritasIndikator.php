<?php

namespace App\Services;

use App\Models\KandidatPrioritas;
use App\Models\PengajuanPlts;
use App\Services\Pengajuan\LocationCatalog;

class KandidatPrioritasIndikator
{
    public function __construct(private LocationCatalog $locations) {}

    public function forCandidate(KandidatPrioritas $candidate, ?array $counts = null): array
    {
        $region = $candidate->wilayah;
        $administration = $this->administrationFromCatalog($region?->kode_referensi);

        return [
            ...$candidate->regionIdentity(),
            'indikator' => $region ? [
                'kabupaten' => $administration['kabupaten'] ?? null,
                'kecamatan' => $administration['kecamatan'] ?? null,
                ...($counts === null ? ['koordinat_wilayah' => $region->villageCoordinates()] : []),
                ...$region->electricityIndicators(),
                ...($counts ?? $this->submissionCounts($region->getKey())),
                'kk_terlayani' => null,
                'persentase_realisasi' => null,
                'plts_selesai' => null,
            ] : null,
        ];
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
        $groups = PengajuanPlts::query()
            ->where('wilayah_id', $region)
            ->selectRaw('status_terkini, COUNT(*) AS jumlah')
            ->groupBy('status_terkini')
            ->get();

        return $this->summarizeStatuses($groups);
    }

    public function forList(\Illuminate\Pagination\LengthAwarePaginator $page): \Illuminate\Pagination\LengthAwarePaginator
    {
        $regions = $page->getCollection()->pluck('wilayah.id')->filter()->unique();
        $groups = PengajuanPlts::query()->whereIn('wilayah_id', $regions)
            ->selectRaw('wilayah_id, status_terkini, COUNT(*) AS jumlah')
            ->groupBy('wilayah_id', 'status_terkini')->get()->groupBy('wilayah_id');

        return $page->through(fn (KandidatPrioritas $candidate) => [
            ...$candidate->attributesToArray(),
            ...$this->forCandidate($candidate, $this->summarizeStatuses($groups->get($candidate->wilayah_id, []))),
        ]);
    }

    private function summarizeStatuses(iterable $groups): array
    {
        $statuses = GovernmentDashboard::STATUSES;
        $counts = array_fill_keys(array_keys($statuses), 0);
        $invalidCount = 0;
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
