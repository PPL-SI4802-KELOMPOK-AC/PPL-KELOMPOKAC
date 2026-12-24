<?php

namespace App\Services;

use App\Services\Map\Geometry;
use App\Services\Pengajuan\LocationCatalog;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only dashboard. No indicator snapshots: each request reads the current database. */
class GovernmentDashboard
{
    public const STATUSES = [
        'diajukan' => 'Diajukan', 'diperiksa' => 'Diperiksa', 'diverifikasi' => 'Diverifikasi',
        'diproses' => 'Diproses', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak',
    ];

    public function __construct(private LocationCatalog $catalog, private DashboardRegions $regions) {}

    private function firstSubmissions(): Builder
    {
        return DB::table('riwayat_status_pengajuan')->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')
            ->where('jenis_tindakan', 'pengajuan_baru')->where('status_baru', 'diajukan')
            ->groupBy('pengajuan_id');
    }
//memanggil data dari data base
    private function submissions(?int $year): Builder
    {
        $query = DB::table('pengajuan_plts as p')
            ->leftJoinSub($this->firstSubmissions(), 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->where(fn ($q) => $q->where('p.status_terkini', '!=', 'draft')->orWhereNull('p.status_terkini'));
        if ($year !== null) {
            $query->where('submitted_at', '>=', "$year-01-01 00:00:00")
                ->where('submitted_at', '<', ($year + 1).'-01-01 00:00:00');
        }

        return $query;
    }

    private function indicatorRegions(?int $year, ?array $regionCodes, ?string $condition): Builder
    {
        $regions = $this->regions->masterRegions($regionCodes, $condition);
        if ($year !== null) {
            $cohort = $this->submissions($year)->select('p.wilayah_id')->whereNotNull('p.wilayah_id');
            $regions->where(function ($q) use ($cohort, $year) {
                $q->whereIn('w.id', $cohort)->orWhereExists(function ($progress) use ($year) {
                    $progress->selectRaw('1')->from('progres_elektrifikasi as e')
                        ->whereColumn('e.wilayah_id', 'w.id')->where('e.status', 'final')
                        ->where('e.tanggal_progres', '>=', "$year-01-01")
                        ->where('e.tanggal_progres', '<', ($year + 1).'-01-01');
                });
            });
        }

        return $regions;
    }

    private function polygonSubmissions(?int $year): Builder
    {
        return $this->submissions($year)->whereIn('p.status_terkini', array_keys(self::STATUSES));
    }

    private function submissionPoints(Builder $submissions, string $code): array
    {
        $locations = $submissions->join('lokasi_pengajuan as l', 'l.pengajuan_id', '=', 'p.id')
            ->whereNotNull(['l.latitude', 'l.longitude'])
            ->whereNotExists(fn (Builder $query) => $query->from('lokasi_pengajuan as other')
                ->whereColumn('other.pengajuan_id', 'l.pengajuan_id')->whereColumn('other.id', '!=', 'l.id'))
            ->orderBy('p.id')->get(['p.id', 'p.status_terkini', 'submitted_at', 'l.latitude', 'l.longitude']);
        if ($locations->isEmpty()) {
            return [];
        }

        $geometry = Geometry::villageBoundary($code);
        if ($geometry === null) {
            return [];
        }

        $points = [];
        foreach ($locations as $location) {
            $point = $this->pointInVillage($location, $geometry);
            if ($point === null) {
                continue;
            }
            [$lat, $lng] = $point;
            $points[] = [
                'id' => (string) $location->id,
                'latitude' => $lat,
                'longitude' => $lng,
                'submitted_at' => $location->submitted_at,
                'status' => self::STATUSES[$location->status_terkini] ?? 'Status belum dikenali',
            ];
        }

        return $points;
    }

    private function statusSubmissions(Builder $submissions, string $code, string $status, int $page): array
    {
        $result = $submissions->where('p.status_terkini', $status)
            ->select(['p.id', 'submitted_at'])
            ->addSelect(['location_address' => DB::table('lokasi_pengajuan as l')
                ->selectRaw('CASE WHEN COUNT(*) = 1 THEN MIN(l.alamat_deskriptif) END')
                ->whereColumn('l.pengajuan_id', 'p.id')])
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('submitted_at')->orderByDesc('p.id')->paginate(10, ['*'], 'halaman', $page);

        $items = $result->getCollection()->map(function ($submission) use ($code, $status) {
            $location = null;
            if (is_string($submission->location_address)) {
                $fields = $this->catalog->addressFields($submission->location_address);
                if ($fields['desa'] === $code) {
                    $village = $this->catalog->selection($fields['kabupaten'], $fields['kecamatan'], $fields['desa']);
                    $location = implode(' · ', [$village['name'], $fields['kecamatan'], $this->catalog->districts()[$fields['kabupaten']]]);
                }
            }

            return [
                'id' => (string) $submission->id,
                'submitted_at' => $submission->submitted_at,
                'location' => $location,
                'status' => self::STATUSES[$status],
            ];
        });

        return ['items' => $items, 'page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()];
    }

    public function areaDetail(array $input, array $filters, ?array $regionCodes): array
    {
        $code = $input['wilayah'];
        $year = $filters['year'];
        $condition = $filters['kondisi'];
        $status = $input['status_pengajuan'] ?? null;
        $page = (int) ($input['halaman'] ?? 1);
        $exactCode = fn ($region) => $region->kode_referensi === $code;
        $regions = $this->regions->masterRegions($regionCodes, $condition)->where('w.kode_referensi', $code)->orderBy('w.id')
            ->get(['w.id', 'w.kode_referensi', 'w.kondisi_listrik', 'w.jumlah_kk_terdampak'])->filter($exactCode);
        $region = $regions->first();
        if (! $region) {
            $exists = $this->regions->masterRegions(null, null)->where('w.kode_referensi', $code)
                ->get(['w.kode_referensi'])->contains($exactCode);

            return ['status' => $exists ? 'outside' : 'missing_master', 'detail' => null];
        }
        $submissions = $this->polygonSubmissions($year)->whereIn('p.wilayah_id', $regions->pluck('id'));
        if ($status !== null) {
            return ['status' => 'available', 'submission_list' => $this->statusSubmissions($submissions, $code, $status, $page)];
        }

        return $this->areaIndicators($region, $submissions, $year);
    }

    public function data(?int $year = null, ?array $regionCodes = null, ?string $condition = null): array
    {
        $scoped = $regionCodes !== null || $condition !== null;
        $query = $this->indicatorRegions($year, $regionCodes, $condition);
        $regions = $this->regions->regionSummary($query, $regionCodes, $condition);
        $submissions = $this->submissionSummary($year, $scoped ? $regions['matchingIds'] : null);
        $years = $this->availableYears();
        $notes = DashboardNotes::notes($regions, $submissions, $scoped);
        $description = DashboardNotes::periodDescription($year, $scoped);
        [$areas, $eligibleCodesById] = $this->regions->polygonAreas($regionCodes, $condition);
        $areasWithSubmissions = $this->polygonSubmissions($year)
            ->join('wilayah as w', 'w.id', '=', 'p.wilayah_id')
            ->where('w.kode_referensi', 'like', '32.%')->distinct()->pluck('p.wilayah_id')
            ->map(fn ($id) => $eligibleCodesById[$id] ?? null)->filter()->unique()->sort()->values()->all();

        return [
            'period' => ['year' => $year, 'label' => $year ? "Tahun $year" : 'Semua periode', 'years' => $years,
                'description' => $description],
            'metrics' => ['submitted' => $submissions['total'], 'mapped' => count($regions['features']), 'target_kk' => $regions['unknownTarget'] ? null : $regions['target'],
                'known_target_kk' => $regions['target'], 'served_kk' => null, 'served_percent' => null, 'completed_plts' => $submissions['completed']],
            'statuses' => $submissions['statuses'],
            'map' => ['type' => 'FeatureCollection', 'features' => $regions['features']],
            'areas' => (object) $areas,
            'areas_with_submissions' => $areasWithSubmissions,
            'follow_up' => ['regions' => $regions['regionCount'], 'unlocated' => $regions['unlocated'], 'unserved' => $regions['unserved'],
                'installed' => null, 'needs_data' => $regions['needsData'], 'waiting' => $submissions['waiting'],
                'unlinked_submissions' => $submissions['unlinked'], 'unlinked_submissions_global' => $submissions['globalUnlinked']],
            'notes' => $notes, 'empty' => $submissions['total'] === 0 && $regions['regionCount'] === 0,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function submissionSummary(?int $year, ?array $matchingIds): array
    {
        $scoped = $matchingIds !== null;
        $submissions = $this->submissions($year);
        if ($scoped) {
            // Use the same master IDs for the map, status counts and completeness notes.
            $submissions->whereIntegerInRaw('p.wilayah_id', $matchingIds);
        }
        // Normalize completed submissions before grouping so spelling variants share one status bucket.
        $statusExpression = "CASE WHEN LOWER(TRIM(p.status_terkini)) = 'selesai' THEN 'selesai' ELSE p.status_terkini END";
        $statusRows = $submissions->selectRaw("$statusExpression AS status_terkini")
            ->selectRaw('COUNT(*) - COUNT(submitted_at) AS undated')
            ->selectRaw('COUNT(DISTINCT p.id) AS total, SUM(CASE WHEN p.wilayah_id IS NULL THEN 1 ELSE 0 END) AS unlinked')
            ->groupByRaw($statusExpression)->get();
        $groups = $statusRows->pluck('total', 'status_terkini');
        $unlinked = (int) $statusRows->sum('unlinked');
        $globalUnlinked = $scoped ? $this->submissions($year)->whereNull('p.wilayah_id')->count() : $unlinked;
        if ($groups->keys()->diff(array_keys(self::STATUSES))->isNotEmpty()) {
            throw new DomainException('Ada status pengajuan di luar enam status layanan. Pemetaan status perlu diperiksa sebelum ringkasan dapat ditampilkan.');
        }
        $statuses = [];
        foreach (self::STATUSES as $key => $label) {
            $statuses[] = ['id' => $key, 'label' => $label, 'count' => (int) ($groups[$key] ?? 0)];
        }
        $total = (int) $groups->sum();
        // A year filter excludes undated rows, but the completeness note still needs them.
        $undated = $year === null ? (int) $statusRows->sum('undated')
            : $this->submissions(null)->whereNull('submitted_at')
                ->when($scoped, fn ($q) => $q->whereIntegerInRaw('p.wilayah_id', $matchingIds))->count();

        $waiting = (int) ($groups['diajukan'] ?? 0);
        $completed = (int) ($groups['selesai'] ?? 0);

        return compact('statuses', 'total', 'waiting', 'completed', 'unlinked', 'globalUnlinked', 'undated');
    }

    private function availableYears(): array
    {
        // The period options stay available while the dashboard figures are filtered.
        $progressYears = DB::table('progres_elektrifikasi')->where('status', 'final')->whereNotNull('tanggal_progres')
            ->selectRaw('SUBSTR(tanggal_progres, 1, 4) AS year');

        return DB::query()->fromSub($this->firstSubmissions(), 'dates')
            ->selectRaw('SUBSTR(submitted_at, 1, 4) AS year')->union($progressYears)
            ->orderByDesc('year')->pluck('year')->map(fn ($year) => (int) $year)->all();
    }

    private function areaIndicators(object $region, Builder $submissions, ?int $year): array
    {
        $statuses = (clone $submissions)
            ->selectRaw('p.status_terkini, COUNT(*) AS total')->groupBy('p.status_terkini')->pluck('total', 'status_terkini');
        $progress = DB::table('progres_elektrifikasi')->where('wilayah_id', $region->id)->where('status', 'final');
        if ($year !== null) {
            $progress->where('tanggal_progres', '>=', "$year-01-01")->where('tanggal_progres', '<', ($year + 1).'-01-01');
        }

        return ['status' => 'available', 'detail' => [
            'condition' => config('wilayah.kondisi_listrik')[$region->kondisi_listrik] ?? $region->kondisi_listrik,
            'affected_kk' => $region->jumlah_kk_terdampak === null ? null : (int) $region->jumlah_kk_terdampak,
            'linked_submissions' => (int) $statuses->sum(),
            'submission_points' => $this->submissionPoints($submissions, $region->kode_referensi),
            'submissions' => $statuses->map(fn ($count, $status) => [
                'id' => $status,
                'status' => self::STATUSES[$status] ?? 'Status belum dikenali', 'count' => (int) $count,
            ])->values(),
            'progress' => $progress->orderByDesc('tanggal_progres')->orderByDesc('id')->limit(10)->get(['tahap_progres', 'tanggal_progres']),
            'unavailable' => ['KK terlayani', 'Persentase realisasi', 'Jumlah unit PLTS terpasang'],
        ]];
    }

    private function pointInVillage(object $location, array $geometry): ?array
    {
        if (! is_numeric($location->latitude) || ! is_numeric($location->longitude)) {
            return null;
        }
        $lat = (float) $location->latitude;
        $lng = (float) $location->longitude;
        if (! Geometry::validCoordinates($lat, $lng)
            || ! Geometry::contains($geometry, [$lng, $lat])) {
            return null;
        }

        return [$lat, $lng];
    }
}
