<?php

namespace App\Services;

use App\Models\KandidatPrioritas;
use App\Models\PengajuanPlts;
use App\Services\Pengajuan\LocationCatalog;

class KandidatPrioritasIndikator
{
    public function __construct(private LocationCatalog $locations) {}

    public function forCandidate(KandidatPrioritas $candidate): array
    {
        $region = $candidate->wilayah;

        return [
            'wilayah_tersedia' => $region !== null,
            'nama_wilayah' => $region?->nama_wilayah ?? $candidate->nama_wilayah_snapshot,
            'kode_referensi' => $region ? $region->kode_referensi : $candidate->kode_referensi_snapshot,
            'indikator' => $region ? [
                'kabupaten' => $this->districtFromCatalog($region->kode_referensi),
                'kondisi_listrik' => $region->kondisi_listrik,
                'kondisi_listrik_label' => config('wilayah.kondisi_listrik')[$region->kondisi_listrik] ?? $region->kondisi_listrik,
                'jumlah_kk_terdampak' => $region->jumlah_kk_terdampak,
                'jumlah_warga_terdampak' => $region->jumlah_warga_terdampak,
                'sumber_data' => $region->sumber_data,
                'data_per_tanggal' => $region->data_per_tanggal,
                'pengajuan_per_status' => $this->submissionCounts($region->getKey()),
                'kk_terlayani' => null,
                'persentase_realisasi' => null,
                'plts_selesai' => null,
            ] : null,
        ];
    }

    private function districtFromCatalog(?string $code): ?string
    {
        if ($code === null || ! preg_match('/^(32)\.(\d{2})\.\d{2}\.\d{4}$/D', $code, $parts)) {
            return null;
        }

        $district = $parts[1].$parts[2];
        foreach ($this->locations->villages($district) as $village) {
            if ($village['code'] === $code) {
                return $this->locations->districts()[$district];
            }
        }

        return null;
    }

    private function submissionCounts(int|string $region): array
    {
        $counts = PengajuanPlts::query()
            ->where('wilayah_id', $region)
            ->whereIn('status_terkini', array_keys(GovernmentDashboard::STATUSES))
            ->selectRaw('status_terkini, COUNT(*) AS jumlah')
            ->groupBy('status_terkini')
            ->pluck('jumlah', 'status_terkini');

        return collect(GovernmentDashboard::STATUSES)->map(fn (string $label, string $status) => [
            'status' => $status,
            'label' => $label,
            'jumlah' => (int) ($counts[$status] ?? 0),
        ])->values()->all();
    }
}
