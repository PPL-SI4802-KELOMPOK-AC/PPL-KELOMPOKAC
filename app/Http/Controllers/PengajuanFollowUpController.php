<?php

namespace App\Http\Controllers;

use App\Events\PengajuanStatusChanged;
use App\Models\PengajuanPlts;
use App\Models\TindakLanjut;
use App\Services\Pengajuan\FinalVerification;
use App\Services\StaffAccess;
use App\Services\StaffPermissionCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function __construct(private FinalVerification $verification, private StaffAccess $access) {}

    public function index(Request $request)
    {
        $ready = Schema::hasTable('tindak_lanjut_pengajuan');
        $pengajuans = PengajuanPlts::query()
            ->when($ready, fn ($query) => $query->addSelect([
                'draf_id' => TindakLanjut::select('id')->whereColumn('pengajuan_id', 'pengajuan_plts.id')->where('aktif', true),
            ]))
            ->whereIn('id', DB::table('inspection_assignments')->select('pengajuan_id')->where('staff_id', $request->user()->id))
            ->where('status_terkini', '!=', 'draft')
            ->orderByDesc('status_diperbarui_pada')->orderByDesc('id')->paginate(15);
        $outcomes = $this->verification->outcomesFor($pengajuans->getCollection()->modelKeys());

        return response()->view('pemerintah.tindak-lanjut.index', compact('pengajuans', 'outcomes', 'ready'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, PengajuanPlts $pengajuan)
    {
        $this->ensureAssigned($request, $pengajuan);
        $ready = Schema::hasTable('tindak_lanjut_pengajuan');
        $draft = $ready ? TindakLanjut::where('pengajuan_id', $pengajuan->id)->where('aktif', true)->first() : null;
        $result = $this->verification->finalResult($pengajuan->id);
        $outcome = $this->verification->decision($result?->outcome);
        $actions = $this->availableActions($pengajuan->status_terkini, $outcome);
        $stale = $draft && ($draft->status_asal !== $pengajuan->status_terkini
            || $draft->hasil_verifikasi_id !== $result?->id || ! isset($actions[$draft->status_tujuan]));
        $terminal = in_array($pengajuan->status_terkini, self::TERMINAL_STATUSES, true);
        $history = DB::table('riwayat_status_pengajuan as r')
            ->leftJoin('users as petugas', 'petugas.id', '=', 'r.diubah_oleh')
            ->select(['r.status_sebelumnya', 'r.status_baru', 'r.created_at', 'r.catatan', 'petugas.name as nama_petugas'])
            ->when($ready, fn ($query) => $query
                ->leftJoin('tindak_lanjut_pengajuan as tl', 'tl.riwayat_status_id', '=', 'r.id')
                ->addSelect('tl.catatan as catatan_petugas'))
            ->where('r.pengajuan_id', $pengajuan->id)->where('r.jenis_tindakan', 'tindak_lanjut')
            ->orderBy('r.created_at')->orderBy('r.id')
            ->get();

        return response()->view('pemerintah.tindak-lanjut.show', compact('pengajuan', 'actions', 'history', 'terminal', 'outcome', 'draft', 'stale', 'ready'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PengajuanPlts $pengajuan)
    {
        return $this->saveDraft($request, $pengajuan);
    }

    public function update(Request $request, PengajuanPlts $pengajuan, int $draf)
    {
        return $this->saveDraft($request, $pengajuan, $draf);
    }

    private function saveDraft(Request $request, PengajuanPlts $pengajuan, ?int $id = null)
    {
        $this->ensureAssigned($request, $pengajuan);
        $input = $request->validate([
            'status_awal' => ['required', Rule::in([...self::INITIAL_STATUSES, ...array_keys(self::ACTIONS)])],
            'tindakan' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'alasan' => ['nullable', 'string', 'max:2000'],
        ], [
            'alasan.max' => 'Catatan maksimal 2000 karakter.',
            'tindakan.in' => 'Tindakan tersebut tidak tersedia.',
        ]);

        DB::transaction(function () use ($request, $pengajuan, $id, $input) {
            $locked = $this->lockSubmission($request, $pengajuan);
            if ($id === null) {
                $draft = new TindakLanjut;
                $draft->pengajuan_id = $locked->id;
                $draft->dibuat_oleh_id = $request->user()->id;
                $draft->status_asal = $input['status_awal'];
            } else {
                $draft = $this->lockDraft($request, $locked, $id);
                $this->ensureEditable($draft);
            }

            $draft->status_tujuan = $input['tindakan'];
            $draft->catatan = $input['alasan'] ?? null;
            $draft->hasil_verifikasi_id = $this->checkTransition($locked, $draft);
            if ($id === null) {
                if (TindakLanjut::where('pengajuan_id', $locked->id)->where('aktif', true)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['tindakan' => 'Draf sudah tersedia. Tinjau draf terbaru.']);
                }
            } else {
                $draft->versi++;
            }
            $draft->save();
        });

        return redirect()->route('pemerintah.tindak-lanjut.show', $pengajuan)
            ->with('status', 'Draf tersimpan. Status pengajuan belum berubah.');
    }

    public function destroy(Request $request, PengajuanPlts $pengajuan, int $draf)
    {
        DB::transaction(function () use ($request, $pengajuan, $draf) {
            $locked = $this->lockSubmission($request, $pengajuan);
            $draft = $this->lockDraft($request, $locked, $draf);
            $this->ensureEditable($draft);
            $draft->delete();
        });

        return redirect()->route('pemerintah.tindak-lanjut.show', $pengajuan)
            ->with('status', 'Draf dihapus. Status pengajuan tetap.');
    }

    public function apply(Request $request, PengajuanPlts $pengajuan, int $draf)
    {
        $applied = DB::transaction(function () use ($request, $pengajuan, $draf) {
            $locked = $this->lockSubmission($request, $pengajuan);
            $draft = $this->lockDraft($request, $locked, $draf);
            if ($draft->sudahDiterapkan()) {
                return false;
            }

            $this->checkTransition($locked, $draft);
            $reason = $draft->status_tujuan === 'ditolak' ? $draft->catatan : null;
            if ($draft->status_tujuan === 'ditolak' && blank($reason)) {
                throw ValidationException::withMessages(['alasan' => 'Isi alasan penolakan sebelum menerapkan draf.']);
            }

            $actor = $request->user()->id;
            try {
                $historyId = $locked->recordFollowUp($draft->status_tujuan, $actor, $reason);
                $draft->diterapkan_oleh_id = $actor;
                $draft->diterapkan_pada = $locked->status_diperbarui_pada;
                $draft->riwayat_status_id = $historyId;
                $draft->aktif = null;
                $draft->save();
            } catch (QueryException $exception) {
                report($exception);
                throw ValidationException::withMessages([
                    'tindakan' => 'Perubahan gagal disimpan. Draf tetap tersedia. Silakan coba lagi.',
                ]);
            }

            event(new PengajuanStatusChanged($locked->id, $historyId, $draft->status_asal, $draft->status_tujuan));

            return true;
        });

        return redirect()->route('pemerintah.tindak-lanjut.show', $pengajuan)
            ->with('status', $applied ? 'Tindak lanjut berhasil disimpan.' : 'Draf ini sudah diterapkan.');
    }

    private function lockSubmission(Request $request, PengajuanPlts $pengajuan): PengajuanPlts
    {
        $locked = PengajuanPlts::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
        abort_unless($this->access->allows($request->user(), StaffPermissionCatalog::FOLLOW_UP), 403);
        $this->ensureAssigned($request, $locked);
        abort_unless(Schema::hasTable('tindak_lanjut_pengajuan'), 503, 'Penyimpanan draf belum tersedia.');

        return $locked;
    }

    private function lockDraft(Request $request, PengajuanPlts $pengajuan, int $id): TindakLanjut
    {
        $draft = TindakLanjut::where('pengajuan_id', $pengajuan->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        $request->validate(['versi' => ['required', 'integer', 'min:1']]);
        if ($draft->versi !== $request->integer('versi')) {
            throw ValidationException::withMessages(['versi' => 'Draf sudah berubah. Tinjau ulang sebelum melanjutkan.']);
        }

        return $draft;
    }

    private function ensureEditable(TindakLanjut $draft): void
    {
        if ($draft->sudahDiterapkan()) {
            throw ValidationException::withMessages(['tindakan' => 'Draf sudah diterapkan dan terkunci.']);
        }
    }

    private function checkTransition(PengajuanPlts $locked, TindakLanjut $draft): int
    {
        if ($draft->status_asal !== $locked->status_terkini) {
            throw ValidationException::withMessages(['tindakan' => 'Status pengajuan sudah berubah. Tinjau ulang draf.']);
        }

        $result = $this->verification->finalResult($locked->id, true);
        $outcome = $this->verification->decision($result?->outcome);
        if ($outcome === null) {
            throw ValidationException::withMessages(['tindakan' => 'Hasil verifikasi final belum tersedia untuk pengajuan ini.']);
        }

        $actions = $this->availableActions($locked->status_terkini, $outcome);
        if (! isset($actions[$draft->status_tujuan]) || ($draft->exists && $draft->hasil_verifikasi_id !== $result->id)) {
            throw ValidationException::withMessages(['tindakan' => 'Tindakan tidak sesuai dengan status atau hasil verifikasi terbaru.']);
        }

        return $result->id;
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
