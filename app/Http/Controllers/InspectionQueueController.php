<?php

namespace App\Http\Controllers;

use App\Models\PengajuanPlts;
use App\Models\User;
use App\Services\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionQueueController extends Controller
{
    private const QUEUE_STATUSES = ['diajukan', 'diperiksa'];

    public function index()
    {
        $pengajuans = PengajuanPlts::query()->with(['user', 'lokasi'])
            ->leftJoin('inspection_assignments as ia', 'ia.pengajuan_id', '=', 'pengajuan_plts.id')
            ->select('pengajuan_plts.*')->whereIn('status_terkini', self::QUEUE_STATUSES)
            ->orderByRaw('ia.id IS NULL DESC')->orderBy('status_diperbarui_pada')->orderBy('pengajuan_plts.id')
            ->paginate(15);
        $assignments = DB::table('inspection_assignments as ia')->join('users as u', 'u.id', '=', 'ia.staff_id')
            ->whereIn('ia.pengajuan_id', $pengajuans->pluck('id'))->get(['ia.pengajuan_id', 'u.name as staff_name'])->keyBy('pengajuan_id');

        return view('pemerintah.inspection-queue.index', compact('pengajuans', 'assignments'));
    }

    public function show(PengajuanPlts $pengajuan)
    {
        abort_if($pengajuan->status_terkini === 'draft', 404);
        $pengajuan->load(['user', 'lokasi', 'bukti']);
        $assignment = DB::table('inspection_assignments as ia')->join('users as u', 'u.id', '=', 'ia.staff_id')
            ->where('ia.pengajuan_id', $pengajuan->id)->first(['ia.*', 'u.name as staff_name']);
        $staff = User::query()->where('role', 'pemerintah')->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user) => app(StaffAccess::class)->allows($user, 'antrean.assign'));
        $canChange = in_array($pengajuan->status_terkini, self::QUEUE_STATUSES, true);

        return view('pemerintah.inspection-queue.show', compact('pengajuan', 'assignment', 'staff', 'canChange'));
    }

    public function assign(Request $request, PengajuanPlts $pengajuan)
    {
        $input = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:users,id'],
            'initial_note' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $pengajuan, $input) {
            $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            $this->ensureQueueable($locked);
            $staff = User::whereKey($input['staff_id'])->where('role', 'pemerintah')->where('is_active', true)->lockForUpdate()->first();
            if (! $staff || ! app(StaffAccess::class)->allows($staff, 'antrean.assign')) {
                throw ValidationException::withMessages(['staff_id' => 'Petugas harus aktif dan memiliki izin pemeriksaan.']);
            }
            DB::table('inspection_assignments')->updateOrInsert(
                ['pengajuan_id' => $locked->id],
                ['staff_id' => $staff->id, 'assigned_by' => $request->user()->id, 'initial_note' => $input['initial_note'] ?? null,
                    'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]
            );
        });

        return redirect()->route('pemerintah.antrean.show', $pengajuan)->with('status', 'Penugasan petugas berhasil disimpan.');
    }

    public function release(Request $request, PengajuanPlts $pengajuan)
    {
        DB::transaction(function () use ($pengajuan) {
            $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            if ($locked->status_terkini === 'diverifikasi' || in_array($locked->status_terkini, ['diproses', 'selesai', 'ditolak'], true)) {
                throw ValidationException::withMessages(['assignment' => 'Penugasan tidak dapat dilepas setelah verifikasi final.']);
            }
            DB::table('inspection_assignments')->where('pengajuan_id', $locked->id)->delete();
        });

        return redirect()->route('pemerintah.antrean.show', $pengajuan)->with('status', 'Penugasan berhasil dilepas.');
    }

    private function ensureQueueable(PengajuanPlts $pengajuan): void
    {
        if (! in_array($pengajuan->status_terkini, self::QUEUE_STATUSES, true)) {
            throw ValidationException::withMessages(['assignment' => 'Hanya pengajuan yang menunggu pemeriksaan yang dapat ditugaskan.']);
        }
    }
}
