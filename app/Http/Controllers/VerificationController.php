<?php

namespace App\Http\Controllers;

use App\Models\BuktiPengajuan;
use App\Models\PengajuanPlts;
use App\Services\Pengajuan\VerificationMapPoint;
use App\Services\R2Configuration;
use App\Services\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerificationController extends Controller
{
    public function index(Request $request)
    {
        $jobs = DB::table('inspection_assignments as ia')->join('pengajuan_plts as p', 'p.id', '=', 'ia.pengajuan_id')
            ->leftJoinSub(PengajuanPlts::firstSubmissionTimes(), 'fs', 'fs.pengajuan_id', '=', 'p.id')
            ->leftJoin('lokasi_pengajuan as l', 'l.pengajuan_id', '=', 'p.id')
            ->leftJoin('verification_results as vr', 'vr.pengajuan_id', '=', 'p.id')
            ->where('ia.staff_id', $request->user()->id)->whereIn('p.status_terkini', ['diajukan', 'diperiksa'])
            ->where(fn ($query) => $query->whereNull('vr.is_final')->orWhere('vr.is_final', false))
            ->orderByRaw('COALESCE(fs.submitted_at, p.status_diperbarui_pada) ASC')
            ->orderBy('p.id')
            ->get(['p.id', 'p.nomor_tiket', 'p.status_terkini', 'p.status_diperbarui_pada', 'l.alamat_deskriptif', 'vr.saved_at']);

        return response()->view('pemerintah.verification.index', compact('jobs'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $pengajuan, VerificationMapPoint $mapPoints)
    {
        $submission = $this->assignedSubmission($request, $pengajuan);
        $submission->load(['user', 'lokasi', 'bukti']);
        $result = DB::table('verification_results as vr')
            ->leftJoin('users as finalizer', 'finalizer.id', '=', 'vr.finalized_by')
            ->where('vr.pengajuan_id', $submission->id)
            ->first(['vr.*', 'finalizer.name as finalizer_name']);
        $canManage = app(StaffAccess::class)->allows($request->user(), 'verifikasi.manage');
        $mapPoint = $mapPoints->forSubmission($submission);

        return response()->view('pemerintah.verification.show', compact('submission', 'result', 'canManage', 'mapPoint'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function evidence(Request $request, int $pengajuan, int $bukti)
    {
        $this->assignedSubmission($request, $pengajuan);
        $evidence = BuktiPengajuan::query()->whereKey($bukti)->where('pengajuan_id', $pengajuan)->firstOrFail();
        $configured = R2Configuration::missing() === [];

        if ($configured) {
            try {
                $url = Storage::disk('r2')->temporaryUrl($evidence->path_file, now()->addMinutes(5));

                return redirect()->away($url)->header('Cache-Control', 'private, no-store');
            } catch (Throwable $exception) {
                Log::warning('Assigned verification evidence could not be accessed.', ['pengajuan_id' => $pengajuan, 'bukti_id' => $bukti,
                    'reason' => class_basename($exception)]);
            }
        }

        $message = $configured
            ? 'Penyimpanan foto belum bisa diakses. Coba lagi nanti.'
            : 'Penyimpanan foto belum dikonfigurasi. Hubungi admin agar foto bukti bisa dibuka.';
        $response = $request->expectsJson()
            ? response()->json(['message' => $message], 503)
            : response()->view('pemerintah.verification.evidence-unavailable', compact('pengajuan', 'bukti', 'message', 'configured'), 503);

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $pengajuan)
    {
        $submission = $this->assignedSubmission($request, $pengajuan);
        $input = $request->validate([
            'outcome' => ['nullable', Rule::in(['layak', 'tidak_layak'])],
            'reason' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);
        DB::transaction(function () use ($request, $submission, $input) {
            $locked = PengajuanPlts::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $this->assertWorkAllowed($request, $locked->id, $locked->status_terkini);
            $existing = DB::table('verification_results')->where('pengajuan_id', $locked->id)->lockForUpdate()->first();
            if ($existing?->is_final) {
                throw ValidationException::withMessages(['result' => 'Hasil sudah final dan tidak dapat diubah.']);
            }
            DB::table('verification_results')->updateOrInsert(['pengajuan_id' => $locked->id], [
                'outcome' => $input['outcome'] ?? null, 'reason' => $input['reason'] ?? null, 'notes' => $input['notes'] ?? null,
                'is_final' => false, 'saved_by' => $request->user()->id, 'saved_at' => now(), 'updated_at' => now(), 'created_at' => now(),
            ]);
        });

        return redirect()->route('pemerintah.verifikasi.show', $pengajuan)->with('status', 'Draf hasil verifikasi berhasil disimpan.');
    }

    public function deleteDraft(Request $request, int $pengajuan)
    {
        $submission = $this->assignedSubmission($request, $pengajuan);
        DB::transaction(function () use ($request, $submission) {
            $locked = PengajuanPlts::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $this->assertWorkAllowed($request, $locked->id, $locked->status_terkini);
            $result = DB::table('verification_results')->where('pengajuan_id', $locked->id);
            if ($result->lockForUpdate()->first()?->is_final) {
                throw ValidationException::withMessages(['result' => 'Hasil sudah final dan tidak dapat dihapus.']);
            }
            $result->delete();
        });

        return redirect()->route('pemerintah.verifikasi.show', $pengajuan)->with('status', 'Draf hasil verifikasi berhasil dihapus.');
    }

    public function finalize(Request $request, int $pengajuan)
    {
        $submission = $this->assignedSubmission($request, $pengajuan);
        $input = $request->validate([
            'outcome' => ['required', Rule::in(['layak', 'tidak_layak'])],
            'reason' => ['nullable', 'string', 'max:4000', Rule::requiredIf(fn () => $request->input('outcome') === 'tidak_layak')],
            'notes' => ['nullable', 'string', 'max:4000'],
        ], ['reason.required' => 'Alasan wajib diisi untuk hasil tidak layak.']);

        $alreadyFinal = DB::transaction(function () use ($request, $submission, $input) {
            $locked = PengajuanPlts::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('verification_results')->where('pengajuan_id', $locked->id)->lockForUpdate()->first();
            if ($existing?->is_final) {
                return true;
            }
            $this->assertWorkAllowed($request, $locked->id, $locked->status_terkini);
            if ($input['outcome'] === 'tidak_layak' && trim((string) ($input['reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi untuk hasil tidak layak.']);
            }
            $this->recordFinalResult($locked, $request->user()->id, $input);

            return false;
        });

        return redirect()->route('pemerintah.verifikasi.show', $pengajuan)->with('status', $alreadyFinal
            ? 'Hasil verifikasi ini sudah pernah difinalkan.' : 'Hasil verifikasi berhasil difinalkan.');
    }

    private function assignedSubmission(Request $request, int $pengajuan): PengajuanPlts
    {
        $submission = PengajuanPlts::query()
            ->leftJoin('inspection_assignments as ia', 'ia.pengajuan_id', '=', 'pengajuan_plts.id')
            ->whereKey($pengajuan)
            ->firstOrFail(['pengajuan_plts.*', 'ia.staff_id as assigned_staff_id', 'ia.initial_note as assignment_note']);
        abort_unless($submission->assigned_staff_id !== null && (int) $submission->assigned_staff_id === (int) $request->user()->id, 403,
            'Pengajuan ini tidak ditugaskan kepada akun Anda.');

        return $submission;
    }

    private function assertWorkAllowed(Request $request, int $pengajuan, string $status): void
    {
        abort_unless(app(StaffAccess::class)->allows($request->user(), 'verifikasi.manage'), 403,
            'Profil petugas tidak memiliki izin verifikasi.');
        $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $pengajuan)->lockForUpdate()->first();
        abort_unless($assignment && (int) $assignment->staff_id === (int) $request->user()->id, 403,
            'Penugasan untuk pengajuan ini sudah berubah.');
        abort_unless(in_array($status, ['diajukan', 'diperiksa'], true), 409,
            'Pengajuan tidak lagi menunggu verifikasi.');
    }

    private function recordFinalResult(PengajuanPlts $locked, int $actorId, array $input): void
    {
        $now = now();
        DB::table('verification_results')->updateOrInsert(['pengajuan_id' => $locked->id], [
            'outcome' => $input['outcome'], 'reason' => $input['reason'] ?? null, 'notes' => $input['notes'] ?? null,
            'is_final' => true, 'saved_by' => $actorId, 'saved_at' => $now,
            'finalized_by' => $actorId, 'finalized_at' => $now, 'updated_at' => $now, 'created_at' => $now,
        ]);
        DB::table('riwayat_status_pengajuan')->insert([
            'pengajuan_id' => $locked->id, 'diubah_oleh' => $actorId,
            'status_sebelumnya' => $locked->status_terkini, 'status_baru' => $locked->status_terkini,
            'jenis_tindakan' => 'hasil_verifikasi', 'hasil_verifikasi' => $input['outcome'],
            'catatan' => $input['reason'] ?? null, 'created_at' => $now,
        ]);
    }
}
