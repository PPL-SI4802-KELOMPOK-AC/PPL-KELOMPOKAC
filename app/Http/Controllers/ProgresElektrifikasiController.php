<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProgresElektrifikasiRequest;
use App\Models\PengajuanPlts;
use App\Models\ProgresElektrifikasi;
use App\Models\Wilayah;
use App\Services\ProgresElektrifikasi\LaporanProgresElektrifikasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgresElektrifikasiController extends Controller
{
    public function index()
    {
        return view('progres.index');
    }

    public function data(Request $request, LaporanProgresElektrifikasi $reports)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'selected' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $query = Wilayah::query()->select(['id', 'nama_wilayah', 'alamat_deskriptif', 'latitude', 'longitude', 'kondisi_listrik', 'jumlah_kk_terdampak']);
        if ($search = trim($filters['q'] ?? '')) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn ($builder) => $builder->whereRaw("nama_wilayah LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("alamat_deskriptif LIKE ? ESCAPE '!'", [$like]));
        }
        $regions = $query->orderBy('nama_wilayah')->orderBy('id')->paginate(15);
        $ids = $regions->getCollection()->pluck('id');
        // Cakupan ringkasan selalu seluruh wilayah, terlepas dari pencarian dan paginasi.
        $finals = $reports->terbaruPerWilayahSampai(now('Asia/Jakarta')->toDateString())->keyBy('wilayah_id');
        $drafts = ProgresElektrifikasi::query()->whereIn('wilayah_id', $ids)->where('status', 'draft')
            ->where('dicatat_oleh', $request->user()->id)->selectRaw('wilayah_id, COUNT(*) AS draft_count')->groupBy('wilayah_id')->get()->keyBy('wilayah_id');
        $regions->getCollection()->transform(function (Wilayah $wilayah) use ($finals, $drafts) {
            $latest = $finals->get($wilayah->id);
            return $wilayah->progressSummary() + [
                'latest_final' => $latest ? $latest->progressDetails() : null,
                'draft_count' => (int) ($drafts->get($wilayah->id)->draft_count ?? 0),
            ];
        });
        return response()->json($regions->toArray() + [
            'summary' => [
                'active' => $finals->whereIn('tahap_progres', ['Survei', 'Pemasangan'])->count(),
                'completed' => $finals->where('tahap_progres', 'Selesai')->count(),
                'served' => $finals->sum('capaian_kk'),
            ],
            'selected_stage' => $finals->get($filters['selected'] ?? null)?->tahap_progres,
        ]);
    }

    public function show(Request $request, Wilayah $wilayah)
    {
        $records = ProgresElektrifikasi::query()->with('pencatat:id,name')
            ->where('wilayah_id', $wilayah->id)
            ->where(fn ($query) => $query->where('status', 'final')
                ->orWhere(fn ($own) => $own->where('status', 'draft')->where('dicatat_oleh', $request->user()->id)))
            ->orderByDesc('tanggal_progres')->orderByDesc('id')->get();
        return response()->json([
            'wilayah' => $wilayah->progressSummary(),
            'catatan' => $records->map(fn ($record) => $record->progressDetails())->values(),
        ]);
    }

    public function submissions(Wilayah $wilayah)
    {
        $submissions = PengajuanPlts::query()->where('wilayah_id', $wilayah->id)
            ->where('status_terkini', '!=', 'draft')->orderByDesc('id')->get(['id', 'nomor_tiket', 'status_terkini']);
        return response()->json($submissions);
    }

    public function store(SaveProgresElektrifikasiRequest $request)
    {
        $input = $request->validated();
        $this->assertSubmissionMatchesRegion($input['pengajuan_id'] ?? null, (int) $input['wilayah_id']);
        $record = ProgresElektrifikasi::create($this->draftPayload($input) + [
            'status' => 'draft', 'dicatat_oleh' => $request->user()->id,
        ]);
        return response()->json(['message' => 'Draf progres disimpan.', 'progres' => $record->progressDetails()], 201);
    }

    public function update(SaveProgresElektrifikasiRequest $request, ProgresElektrifikasi $progres)
    {
        $this->authorizeDraft($request, $progres);
        $input = $request->validated();
        abort_unless((int) $input['wilayah_id'] === (int) $progres->wilayah_id, 422, 'Wilayah draf tidak dapat diganti.');
        $this->assertSubmissionMatchesRegion($input['pengajuan_id'] ?? null, (int) $progres->wilayah_id);
        $progres->fill($this->draftPayload($input))->save();
        return response()->json(['message' => 'Draf progres diperbarui.', 'progres' => $progres->fresh()->progressDetails()]);
    }

    public function finalize(Request $request, ProgresElektrifikasi $progres)
    {
        $this->authorizeDraft($request, $progres);
        $progres->validateCompleteness();

        DB::transaction(function () use ($request, $progres) {
            $fresh = $this->lockDraft($progres, $request->user()->id);
            $this->assertSubmissionMatchesRegion($fresh->pengajuan_id, (int) $fresh->wilayah_id);
            $previous = ProgresElektrifikasi::query()->where('wilayah_id', $fresh->wilayah_id)->where('status', 'final')
                ->orderByDesc('tanggal_progres')->orderByDesc('id')->lockForUpdate()->first();
            $fresh->finalizeBy($request->user()->id, $previous);
        });
        return response()->json(['message' => 'Catatan progres difinalkan.', 'progres' => $progres->fresh()->progressDetails()]);
    }

    public function correct(SaveProgresElektrifikasiRequest $request, ProgresElektrifikasi $progres)
    {
        abort_unless($progres->status === 'final', 409, 'Koreksi hanya dapat dibuat dari catatan final.');
        $input = $request->validated();
        $reason = trim((string) ($input['alasan_koreksi'] ?? ''));
        if ($reason === '') throw ValidationException::withMessages(['alasan_koreksi' => 'Alasan koreksi wajib diisi.']);
        $regionId = (int) $progres->wilayah_id;
        if (isset($input['wilayah_id']) && (int) $input['wilayah_id'] !== $regionId) {
            throw ValidationException::withMessages(['wilayah_id' => 'Wilayah koreksi harus sama dengan catatan asal.']);
        }
        $input['wilayah_id'] = $regionId;
        $this->assertSubmissionMatchesRegion($input['pengajuan_id'] ?? $progres->pengajuan_id, $regionId);
        $record = ProgresElektrifikasi::create($this->draftPayload($input + $progres->correctionDefaults()) + [
            'pengajuan_id' => $input['pengajuan_id'] ?? $progres->pengajuan_id,
            'status' => 'draft', 'dicatat_oleh' => $request->user()->id,
            'dikoreksi_dari_id' => $progres->id, 'alasan_koreksi' => $reason,
        ]);
        return response()->json(['message' => 'Draf koreksi dibuat. Catatan final lama tetap tersimpan.', 'progres' => $record->progressDetails()], 201);
    }

    public function destroy(Request $request, ProgresElektrifikasi $progres)
    {
        $this->authorizeDraft($request, $progres);
        $progres->delete();
        return response()->json(['message' => 'Draf progres dihapus.']);
    }

    private function authorizeDraft(Request $request, ProgresElektrifikasi $progres): void
    {
        abort_unless($progres->status === 'draft' && (int) $progres->dicatat_oleh === (int) $request->user()->id, 403,
            'Hanya draf milik Anda yang dapat diubah atau dihapus.');
    }

    private function assertSubmissionMatchesRegion(?int $submissionId, int $regionId): void
    {
        if ($submissionId === null) return;
        $matches = PengajuanPlts::query()->whereKey($submissionId)->where('wilayah_id', $regionId)->exists();
        if (! $matches) throw ValidationException::withMessages(['pengajuan_id' => 'Pengajuan harus berasal dari wilayah yang dipilih.']);
    }

    private function draftPayload(array $input): array
    {
        return [
            'wilayah_id' => $input['wilayah_id'], 'pengajuan_id' => $input['pengajuan_id'] ?? null,
            'tahap_progres' => $input['tahap'] ?? null, 'tanggal_progres' => $input['tanggal_progres'] ?? null,
            'capaian_kk' => $input['capaian_kk'] ?? null, 'catatan_progres' => $input['keterangan'] ?? null,
            'alasan_koreksi' => $input['alasan_koreksi'] ?? null,
        ];
    }

    private function lockDraft(ProgresElektrifikasi $progres, int $userId): ProgresElektrifikasi
    {
        Wilayah::query()->whereKey($progres->wilayah_id)->lockForUpdate()->firstOrFail();
        $fresh = ProgresElektrifikasi::query()->whereKey($progres->id)->lockForUpdate()->firstOrFail();
        abort_unless($fresh->status === 'draft' && (int) $fresh->dicatat_oleh === (int) $userId, 403);

        return $fresh;
    }
}
