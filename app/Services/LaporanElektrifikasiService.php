<?php

namespace App\Services;

use App\Services\Pengajuan\LocationCatalog;
use App\Services\ProgresElektrifikasi\LaporanProgresElektrifikasi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LaporanElektrifikasiService
{
    public function __construct(
        private LocationCatalog $catalog,
        private LaporanProgresElektrifikasi $progressReports,
    ) {}

    public function preview(array $filters): array
    {
        $districts = $this->catalog->districts();
        $districtCode = $filters['kabupaten'] ?? null;
        $districtName = $districtCode === null ? 'Semua kabupaten/kota' : ($districts[$districtCode] ?? $districtCode);
        [$groups, $regionToDistrict] = $this->groupRegions($districts, $districtCode);
        $this->addSubmissions($groups, $filters);
        $this->addFinalProgress($groups, $regionToDistrict, $filters['periode_akhir']);
        $rows = array_values($groups);
        $total = ['kabupaten' => 'Total', 'wilayah' => 0, 'pengajuan' => 0, 'plts_selesai' => 0, 'kk_sasaran' => null, 'kk_terlayani' => 0];
        foreach ($rows as $row) {
            $total['wilayah'] += $row['wilayah'];
            $total['pengajuan'] += $row['pengajuan'];
            $total['plts_selesai'] += $row['plts_selesai'];
            $total['kk_terlayani'] += $row['kk_terlayani'];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'summary' => [
                'pengajuan' => $total['pengajuan'],
                'wilayah' => $total['wilayah'],
                'plts_selesai' => $total['plts_selesai'],
                'kk_terlayani' => $total['kk_terlayani'],
                'kk_sasaran' => null,
            ],
            'district_name' => $districtName,
            'generated_at' => now(),
        ];
    }

    private function emptyGroup(string $code, string $name): array
    {
        return ['kode' => $code, 'kabupaten' => $name, 'wilayah' => 0, 'pengajuan' => 0,
            'plts_selesai' => 0, 'kk_sasaran' => null, 'kk_terlayani' => 0];
    }

    private function groupRegions(array $districts, ?string $districtCode): array
    {
        $groups = [];
        $validRegionCodes = [];
        foreach ($districts as $code => $name) {
            if ($districtCode !== null && (string) $districtCode !== (string) $code) continue;
            $groups[$code] = $this->emptyGroup($code, $name);
            $validRegionCodes[$code] = array_fill_keys(array_column($this->catalog->villages($code), 'code'), true);
        }

        $regionRows = DB::table('wilayah')->select(['id', 'kode_referensi'])
            ->where('kode_referensi', 'like', '32.%')->orderBy('id')->get();
        $regionToDistrict = [];
        foreach ($regionRows as $region) {
            $code = substr(str_replace('.', '', (string) $region->kode_referensi), 0, 4);
            if (! isset($groups[$code]) || ! isset($validRegionCodes[$code][$region->kode_referensi])) continue;
            $regionToDistrict[(int) $region->id] = $code;
            $groups[$code]['wilayah']++;
        }

        return [$groups, $regionToDistrict];
    }

    private function addFinalProgress(array &$groups, array $regionToDistrict, string $endDate): void
    {
        $progressByRegion = $this->progressReports->terbaruPerWilayahSampai($endDate);
        foreach ($progressByRegion as $progress) {
            $regionId = (int) $progress->wilayah_id;
            $code = $regionToDistrict[$regionId] ?? null;
            if ($code === null) continue;
            $groups[$code]['kk_terlayani'] += (int) ($progress->capaian_kk ?? 0);
            if ($progress->tahap_progres === 'Selesai') $groups[$code]['plts_selesai']++;
        }
    }

    private function addSubmissions(array &$groups, array $filters): void
    {
        $districtCode = $filters['kabupaten'] ?? null;
        $start = CarbonImmutable::parse($filters['periode_awal'])->startOfDay();
        $endExclusive = CarbonImmutable::parse($filters['periode_akhir'])->addDay()->startOfDay();

        $firstSubmission = DB::table('riwayat_status_pengajuan')->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')
            ->where('jenis_tindakan', 'pengajuan_baru')->where('status_baru', 'diajukan')->groupBy('pengajuan_id');
        $submissions = DB::table('pengajuan_plts as p')
            ->joinSub($firstSubmission, 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->join('wilayah as w', 'w.id', '=', 'p.wilayah_id')
            ->where('first_submission.submitted_at', '>=', $start->toDateTimeString())
            ->where('first_submission.submitted_at', '<', $endExclusive->toDateTimeString())
            ->where(fn ($query) => $query->whereNull('p.status_terkini')->orWhere('p.status_terkini', '!=', 'draft'))
            ->when($filters['status_filter'] ?? null, fn ($query, $status) => $query->where('p.status_terkini', $status))
            ->when($districtCode !== null, fn ($query) => $query->where('w.kode_referensi', 'like', substr($districtCode, 0, 2).'.'.substr($districtCode, 2, 2).'.%'))
            ->selectRaw("REPLACE(SUBSTRING(w.kode_referensi, 1, 5), '.', '') AS district_code, COUNT(DISTINCT p.id) AS total")
            ->groupBy('district_code')->get();
        foreach ($submissions as $row) {
            if (isset($groups[$row->district_code])) $groups[$row->district_code]['pengajuan'] = (int) $row->total;
        }
    }
}
