<?php

namespace App\Http\Controllers;

use App\Models\PengajuanPlts;
use App\Models\User;
use App\Services\InspectionQueue;
use App\Services\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionQueueController extends Controller
{
    private const ASSIGNMENTS_ALIAS = 'inspection_assignments as ia';

    public function index(Request $request, InspectionQueue $queue)
    {
        [$filters, $pending, $pengajuans, $selected] = $queue->page($request);
        $selectedOnPage = $selected && $pengajuans->getCollection()->contains('id', $selected->id);
        $filterStaff = User::query()->whereIn('id', DB::table(self::ASSIGNMENTS_ALIAS)
            ->whereIn('ia.pengajuan_id', $pending->select('pengajuan_plts.id'))->select('ia.staff_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        $selectedAssignment = $selected?->assignment_id === null ? null : (object) [
            'id' => $selected->assignment_id, 'staff_id' => $selected->staff_id,
            'staff_name' => $selected->staff_name, 'initial_note' => $selected->initial_note,
        ];
        $canOpenVerification = $this->canOpenVerification($request, $selectedAssignment);
        if ($canOpenVerification) {
            $selected->load('bukti');
        } else {
            $selected?->loadCount('bukti');
        }
        $canManageAssignment = $selected && $request->user()->can('staff.permission', 'antrean.assign');
        $staff = $canManageAssignment ? app(StaffAccess::class)->assignableStaff() : collect();

        return response()->view('pemerintah.inspection-queue.index', compact(
            'pengajuans', 'filters', 'selected', 'selectedAssignment', 'canOpenVerification',
            'selectedOnPage', 'canManageAssignment', 'staff', 'filterStaff',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, PengajuanPlts $pengajuan)
    {
        abort_if($pengajuan->status_terkini === 'draft', 404);
        $pengajuan->load(['user', 'lokasi']);
        $assignment = DB::table(self::ASSIGNMENTS_ALIAS)->join('users as u', 'u.id', '=', 'ia.staff_id')
            ->where('ia.pengajuan_id', $pengajuan->id)->first(['ia.*', 'u.name as staff_name']);
        $canOpenVerification = $this->canOpenVerification($request, $assignment);
        if ($canOpenVerification) {
            $pengajuan->load('bukti');
        } else {
            $pengajuan->loadCount('bukti');
        }
        $canChange = in_array($pengajuan->status_terkini, InspectionQueue::STATUSES, true)
            && ! $this->hasFinalVerification($pengajuan);
        $canManageAssignment = $canChange && $request->user()->can('staff.permission', 'antrean.assign');
        $staff = $canManageAssignment ? app(StaffAccess::class)->assignableStaff() : collect();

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

    private function ensureQueueable(PengajuanPlts $pengajuan): void
    {
        if (! in_array($pengajuan->status_terkini, InspectionQueue::STATUSES, true) || $this->hasFinalVerification($pengajuan)) {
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
