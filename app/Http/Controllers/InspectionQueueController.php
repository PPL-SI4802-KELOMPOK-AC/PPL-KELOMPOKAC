<?php

namespace App\Http\Controllers;

use App\Models\PengajuanPlts;
use App\Models\User;
use App\Services\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionQueueController extends Controller
{
    private const QUEUE_STATUSES = ['diajukan', 'diperiksa'];

    public function index(Request $request)
    {
        $term = $request->query('q');
        $status = $request->query('status');
        $assignmentStatus = $request->query('penugasan');
        $filters = [
            'q' => is_string($term) ? mb_substr(trim($term), 0, 100) : '',
            'status' => in_array($status, self::QUEUE_STATUSES, true) ? $status : '',
            'penugasan' => in_array($assignmentStatus, ['assigned', 'unassigned'], true) ? $assignmentStatus : '',
            'staff_id' => filter_var($request->query('staff_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '',
        ];

        $pending = PengajuanPlts::query()->whereIn('status_terkini', self::QUEUE_STATUSES)
            ->whereNotIn('pengajuan_plts.id', DB::table('verification_results')->where('is_final', true)->select('pengajuan_id'));
        $queue = (clone $pending)->with(['user', 'lokasi'])
            ->leftJoin('inspection_assignments as ia', 'ia.pengajuan_id', '=', 'pengajuan_plts.id')
            ->select('pengajuan_plts.*');

        if ($filters['q'] !== '') {
            $pattern = '%'.strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $queue->where(fn ($query) => $query
                ->whereRaw("LOWER(pengajuan_plts.nomor_tiket) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('user', fn ($user) => $user->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]))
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

        $pengajuans = $queue
            ->orderByRaw('ia.id IS NULL DESC')->orderBy('status_diperbarui_pada')->orderBy('pengajuan_plts.id')
            ->paginate(15)->appends(array_filter($filters, fn ($value) => $value !== ''));

        $selectedId = filter_var($request->query('pengajuan'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $selected = $pengajuans->getCollection()->firstWhere('id', $selectedId);
        if (! $selected && $selectedId) {
            $selected = (clone $pending)->with(['user', 'lokasi'])->find($selectedId);
        }
        $selected ??= $pengajuans->first();
        $selectedOnPage = $selected && $pengajuans->getCollection()->contains('id', $selected->id);
        $ids = $pengajuans->pluck('id');
        if ($selected && ! $selectedOnPage) {
            $ids->push($selected->id);
        }
        $assignments = DB::table('inspection_assignments as ia')->join('users as u', 'u.id', '=', 'ia.staff_id')
            ->whereIn('ia.pengajuan_id', $ids)->get(['ia.id', 'ia.pengajuan_id', 'ia.staff_id', 'ia.initial_note', 'u.name as staff_name'])->keyBy('pengajuan_id');

        $filterStaff = User::query()->whereIn('id', DB::table('inspection_assignments as ia')
            ->whereIn('ia.pengajuan_id', $pending->select('pengajuan_plts.id'))->select('ia.staff_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        $selectedAssignment = $assignments[$selected?->id] ?? null;
        $canOpenVerification = $this->canOpenVerification($request, $selectedAssignment);
        if ($canOpenVerification) {
            $selected->load('bukti');
        } else {
            $selected?->loadCount('bukti');
        }
        $canManageAssignment = $selected && $request->user()->can('staff.permission', 'antrean.assign');
        $staff = $canManageAssignment ? $this->assignableStaff() : collect();

        return response()->view('pemerintah.inspection-queue.index', compact(
            'pengajuans', 'assignments', 'filters', 'selected', 'selectedAssignment', 'canOpenVerification',
            'selectedOnPage', 'canManageAssignment', 'staff', 'filterStaff',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, PengajuanPlts $pengajuan)
    {
        abort_if($pengajuan->status_terkini === 'draft', 404);
        $pengajuan->load(['user', 'lokasi']);
        $assignment = DB::table('inspection_assignments as ia')->join('users as u', 'u.id', '=', 'ia.staff_id')
            ->where('ia.pengajuan_id', $pengajuan->id)->first(['ia.*', 'u.name as staff_name']);
        $canOpenVerification = $this->canOpenVerification($request, $assignment);
        if ($canOpenVerification) {
            $pengajuan->load('bukti');
        } else {
            $pengajuan->loadCount('bukti');
        }
        $canChange = in_array($pengajuan->status_terkini, self::QUEUE_STATUSES, true)
            && ! $this->hasFinalVerification($pengajuan);
        $canManageAssignment = $canChange && $request->user()->can('staff.permission', 'antrean.assign');
        $staff = $canManageAssignment ? $this->assignableStaff() : collect();

        return response()->view('pemerintah.inspection-queue.show', compact(
            'pengajuan', 'assignment', 'staff', 'canChange', 'canManageAssignment', 'canOpenVerification',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function assign(Request $request, PengajuanPlts $pengajuan)
    {
        $returnUrl = $this->assignmentReturnUrl($request, $pengajuan);
        try {
            $input = $request->validate([
                'staff_id' => ['required', 'integer', 'exists:users,id'],
                'initial_note' => ['nullable', 'string', 'max:2000'],
                'expected_assignment_id' => ['nullable', 'integer', 'min:1'],
            ]);
            DB::transaction(function () use ($request, $pengajuan, $input) {
                $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
                $this->ensureQueueable($locked);

                $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $locked->id);
                $currentId = $assignment->lockForUpdate()->value('id');
                if ((int) ($input['expected_assignment_id'] ?? 0) !== (int) ($currentId ?? 0)) {
                    throw ValidationException::withMessages([
                        'assignment' => 'Penugasan sudah berubah. Tinjau penanggung jawab terbaru sebelum menyimpan kembali.',
                    ]);
                }

                $staff = User::whereKey($input['staff_id'])->where('role', 'pemerintah')->where('is_active', true)->lockForUpdate()->first();
                if (! $staff || ! app(StaffAccess::class)->allows($staff, 'antrean.assign')) {
                    throw ValidationException::withMessages(['staff_id' => 'Petugas harus aktif dan memiliki izin pemeriksaan.']);
                }
                $assignedAt = now();
                $values = [
                    'staff_id' => $staff->id,
                    'assigned_by' => $request->user()->id,
                    'initial_note' => $input['initial_note'] ?? null,
                    'assigned_at' => $assignedAt,
                    'updated_at' => $assignedAt,
                ];
                if ($currentId === null) {
                    $assignment->insert($values + ['pengajuan_id' => $locked->id, 'created_at' => $assignedAt]);
                } else {
                    $assignment->update($values);
                }
            }, 3);
        } catch (ValidationException $exception) {
            if ($request->boolean('return_to_queue')) {
                $exception->redirectTo($returnUrl);
            }
            throw $exception;
        }

        return redirect()->to($returnUrl)->with('status', 'Penugasan petugas berhasil disimpan.');
    }

    public function release(Request $request, PengajuanPlts $pengajuan)
    {
        $returnUrl = $this->assignmentReturnUrl($request, $pengajuan);
        try {
            DB::transaction(function () use ($pengajuan) {
                $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
                if (in_array($locked->status_terkini, ['diverifikasi', 'diproses', 'selesai', 'ditolak'], true) || $this->hasFinalVerification($locked)) {
                    throw ValidationException::withMessages(['assignment' => 'Penugasan tidak dapat dilepas setelah verifikasi final.']);
                }
                DB::table('inspection_assignments')->where('pengajuan_id', $locked->id)->delete();
            });
        } catch (ValidationException $exception) {
            if ($request->boolean('return_to_queue')) {
                $exception->redirectTo($returnUrl);
            }
            throw $exception;
        }

        return redirect()->to($returnUrl)->with('status', 'Penugasan berhasil dilepas.');
    }

    private function assignmentReturnUrl(Request $request, PengajuanPlts $pengajuan): string
    {
        if (! $request->boolean('return_to_queue')) {
            return route('pemerintah.antrean.show', $pengajuan);
        }

        $queueFilters = $request->query('queue_filters');
        $filters = is_array($queueFilters)
            ? Arr::only($queueFilters, ['q', 'status', 'penugasan', 'staff_id', 'page'])
            : Arr::only($request->query(), ['q', 'status', 'penugasan', 'page']);

        return route('pemerintah.antrean.index', ['pengajuan' => $pengajuan->id] + $filters).'#inspection-preview';
    }

    private function assignableStaff()
    {
        return User::query()->where('role', 'pemerintah')->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user) => app(StaffAccess::class)->allows($user, 'antrean.assign'));
    }

    private function ensureQueueable(PengajuanPlts $pengajuan): void
    {
        if (! in_array($pengajuan->status_terkini, self::QUEUE_STATUSES, true) || $this->hasFinalVerification($pengajuan)) {
            throw ValidationException::withMessages(['assignment' => 'Hanya pengajuan yang menunggu pemeriksaan yang dapat ditugaskan.']);
        }
    }

    private function hasFinalVerification(PengajuanPlts $pengajuan): bool
    {
        return DB::table('verification_results')->where('pengajuan_id', $pengajuan->id)->where('is_final', true)->exists();
    }

    private function canOpenVerification(Request $request, ?object $assignment): bool
    {
        $user = $request->user();

        return $assignment && (int) $assignment->staff_id === (int) $user->id
            && $user->can('staff.permission', 'verifikasi.view');
    }
}
