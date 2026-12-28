<?php

namespace App\Services;

use App\Models\PengajuanPlts;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class InspectionQueue
{
    public const STATUSES = ['diajukan', 'diperiksa'];

    public function page(Request $request): array
    {
        $filters = $this->queueFilters($request);
        $pending = PengajuanPlts::query()->whereIn('status_terkini', self::STATUSES)
            ->whereNotIn('pengajuan_plts.id', DB::table('verification_results')->where('is_final', true)->select('pengajuan_id'));
        $pengajuans = $this->queuePage($pending, $filters);
        $selected = $this->selectedSubmission($request, $pengajuans, $pending);

        return [$filters, $pending, $pengajuans, $selected];
    }

    private function queueFilters(Request $request): array
    {
        $term = $request->query('q');
        $status = $request->query('status');
        $assignmentStatus = $request->query('penugasan');
        return [
            'q' => is_string($term) ? mb_substr(trim($term), 0, 100) : '',
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'penugasan' => in_array($assignmentStatus, ['assigned', 'unassigned'], true) ? $assignmentStatus : '',
            'staff_id' => filter_var($request->query('staff_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '',
        ];
    }

    private function withQueueDetails(Builder $pending): Builder
    {
        return (clone $pending)->with('lokasi')
            ->leftJoin('inspection_assignments as ia', 'ia.pengajuan_id', '=', 'pengajuan_plts.id')
            ->leftJoin('users as applicant', 'applicant.id', '=', 'pengajuan_plts.user_id')
            ->leftJoin('users as officer', 'officer.id', '=', 'ia.staff_id')
            ->select('pengajuan_plts.*', 'applicant.name as applicant_name', 'officer.name as staff_name',
                'ia.id as assignment_id', 'ia.staff_id', 'ia.initial_note');
    }

    private function queuePage(Builder $pending, array $filters): LengthAwarePaginator
    {
        $queue = $this->withQueueDetails($pending)
            ->leftJoinSub(PengajuanPlts::firstSubmissionTimes(), 'fs', 'fs.pengajuan_id', '=', 'pengajuan_plts.id');

        if ($filters['q'] !== '') {
            $pattern = '%'.strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $queue->where(fn ($query) => $query
                ->whereRaw("LOWER(pengajuan_plts.nomor_tiket) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(applicant.name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('lokasi', fn ($location) => $location->whereRaw("LOWER(alamat_deskriptif) LIKE ? ESCAPE '!'", [$pattern])));
        }
        if ($filters['status'] !== '') {
            $queue->where('status_terkini', $filters['status']);
        }
        if ($filters['staff_id'] !== '') {
            $queue->where('ia.staff_id', $filters['staff_id']);
        }
        match ($filters['penugasan']) {
            'assigned' => $queue->whereNotNull('ia.id'),
            'unassigned' => $queue->whereNull('ia.id'),
            default => null,
        };

        return $queue
            ->orderByRaw('ia.id IS NULL DESC')
            ->orderByRaw('COALESCE(fs.submitted_at, pengajuan_plts.status_diperbarui_pada) ASC')
            ->orderBy('pengajuan_plts.id')
            ->paginate(15)->appends(array_filter($filters, fn ($value) => $value !== ''));
    }

    private function selectedSubmission(Request $request, LengthAwarePaginator $pengajuans, Builder $pending): ?PengajuanPlts
    {
        $selectedId = filter_var($request->query('pengajuan'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $selected = $pengajuans->getCollection()->firstWhere('id', $selectedId);
        if (! $selected && $selectedId) {
            $selected = $this->withQueueDetails($pending)->find($selectedId);
        }

        return $selected ?? $pengajuans->first();
    }
}
