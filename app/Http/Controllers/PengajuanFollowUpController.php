<?php

namespace App\Http\Controllers;

use App\Events\PengajuanStatusChanged;
use App\Models\PengajuanPlts;
use App\Services\Pengajuan\FinalVerification;
use App\Services\StaffAccess;
use App\Services\StaffPermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengajuanFollowUpController extends Controller
{
    private const ACTIONS = [
        'diverifikasi' => 'Konfirmasi verifikasi',
        'ditolak' => 'Tolak pengajuan',
        'diproses' => 'Mulai tindak lanjut',
        'selesai' => 'Selesaikan tindak lanjut',
    ];

    private const INITIAL_STATUSES = ['diajukan', 'diperiksa'];

    private const TERMINAL_STATUSES = ['ditolak', 'selesai'];

    public function index(Request $request, FinalVerification $verification)
    {
        $pengajuans = PengajuanPlts::query()
            ->whereIn('id', DB::table('inspection_assignments')->select('pengajuan_id')->where('staff_id', $request->user()->id))
            ->where('status_terkini', '!=', 'draft')
            ->orderByDesc('status_diperbarui_pada')->orderByDesc('id')->paginate(15);
        $outcomes = $verification->outcomesFor($pengajuans->getCollection()->modelKeys());

        return response()->view('pemerintah.tindak-lanjut.index', compact('pengajuans', 'outcomes'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, PengajuanPlts $pengajuan, FinalVerification $verification)
    {
        $this->ensureAssigned($request, $pengajuan);
        $outcome = $verification->outcomeFor($pengajuan->id);
        $actions = $this->availableActions($pengajuan->status_terkini, $outcome);
        $terminal = in_array($pengajuan->status_terkini, self::TERMINAL_STATUSES, true);
        $history = DB::table('riwayat_status_pengajuan as r')
            ->leftJoin('users as petugas', 'petugas.id', '=', 'r.diubah_oleh')
            ->where('r.pengajuan_id', $pengajuan->id)->where('r.jenis_tindakan', 'tindak_lanjut')
            ->orderBy('r.created_at')->orderBy('r.id')
            ->get(['r.status_sebelumnya', 'r.status_baru', 'r.created_at', 'r.catatan', 'petugas.name as nama_petugas']);

        return response()->view('pemerintah.tindak-lanjut.show', compact('pengajuan', 'actions', 'history', 'terminal', 'outcome'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PengajuanPlts $pengajuan, FinalVerification $verification, StaffAccess $access)
    {
        $this->ensureAssigned($request, $pengajuan);
        $input = $request->validate([
            'status_awal' => ['required', Rule::in([...self::INITIAL_STATUSES, ...array_keys(self::ACTIONS)])],
            'tindakan' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'alasan' => ['nullable', 'required_if:tindakan,ditolak', 'string', 'max:2000'],
        ], [
            'alasan.required_if' => 'Isi alasan penolakan sebelum menyimpan.',
            'alasan.max' => 'Alasan penolakan maksimal 2000 karakter.',
            'tindakan.in' => 'Tindakan tersebut tidak tersedia.',
        ]);

        DB::transaction(function () use ($request, $pengajuan, $input, $verification, $access) {
            $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            abort_unless($access->allows($request->user(), StaffPermissionCatalog::FOLLOW_UP), 403);
            $this->ensureAssigned($request, $locked);
            $previous = $locked->status_terkini;
            $next = $input['tindakan'];

            if ($previous !== $input['status_awal']) {
                throw ValidationException::withMessages([
                    'tindakan' => 'Status pengajuan sudah berubah. Tinjau status terbaru sebelum memilih tindakan.',
                ]);
            }

            $outcome = $verification->outcomeFor($locked->id);
            if (! array_key_exists($next, $this->availableActions($previous, $outcome))) {
                throw ValidationException::withMessages([
                    'tindakan' => $outcome === null
                        ? 'Hasil verifikasi final belum tersedia untuk pengajuan ini.'
                        : 'Tindakan tersebut tidak diizinkan untuk status dan hasil verifikasi ini.',
                ]);
            }

            $actedAt = now();
            $locked->status_terkini = $next;
            $locked->status_diperbarui_pada = $actedAt;
            $locked->save();

            $historyId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $locked->id,
                'diubah_oleh' => $request->user()->id,
                'status_sebelumnya' => $previous,
                'status_baru' => $next,
                'jenis_tindakan' => 'tindak_lanjut',
                'catatan' => $next === 'ditolak' ? $input['alasan'] : null,
                'created_at' => $actedAt,
            ]);

            event(new PengajuanStatusChanged($locked->id, $historyId, $previous, $next));
        });

        return redirect()->route('pemerintah.tindak-lanjut.show', $pengajuan)
            ->with('status', 'Tindak lanjut berhasil disimpan.');
    }

    private function ensureAssigned(Request $request, PengajuanPlts $pengajuan): void
    {
        abort_if($pengajuan->status_terkini === 'draft', 404);
        abort_unless(DB::table('inspection_assignments')->where('pengajuan_id', $pengajuan->id)
            ->where('staff_id', $request->user()->id)->exists(), 403, 'Pengajuan ini tidak ditugaskan kepada Anda.');
    }

    private function availableActions(string $status, ?string $outcome): array
    {
        if ($outcome === FinalVerification::SUPPORTS_REJECTION && in_array($status, self::INITIAL_STATUSES, true)) {
            return ['ditolak' => self::ACTIONS['ditolak']];
        }
        if ($outcome !== FinalVerification::SUPPORTS_CONTINUATION) {
            return [];
        }

        $next = match ($status) {
            'diajukan', 'diperiksa' => 'diverifikasi',
            'diverifikasi' => 'diproses',
            'diproses' => 'selesai',
            default => null,
        };

        return $next === null ? [] : [$next => self::ACTIONS[$next]];
    }
}
