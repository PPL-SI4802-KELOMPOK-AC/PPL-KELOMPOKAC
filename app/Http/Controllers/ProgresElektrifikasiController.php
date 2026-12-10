<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProgresElektrifikasiRequest;
use App\Models\PengajuanPlts;
use App\Models\ProgresElektrifikasi;
use App\Models\Wilayah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgresElektrifikasiController extends Controller
{
    private const TAHAP = ['Survei' => 1, 'Pemasangan' => 2, 'Selesai' => 3];

    public function index()
    {
        return view('progres.index');
    }

    public function data(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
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
        $finals = ProgresElektrifikasi::query()->with('pencatat:id,name')->whereIn('wilayah_id', $ids)
            ->where('status', 'final')->orderByDesc('tanggal_progres')->orderByDesc('id')->get()
            ->groupBy('wilayah_id')->map(fn ($records) => $records->first());
        $drafts = ProgresElektrifikasi::query()->whereIn('wilayah_id', $ids)->where('status', 'draft')
            ->where('dicatat_oleh', $request->user()->id)->selectRaw('wilayah_id, COUNT(*) AS draft_count')->groupBy('wilayah_id')->get()->keyBy('wilayah_id');
        $regions->getCollection()->transform(function (Wilayah $wilayah) use ($finals, $drafts) {
            $latest = $finals->get($wilayah->id);
            return [
                'id' => $wilayah->id,
                'nama' => $wilayah->nama_wilayah,
                'alamat' => $wilayah->alamat_deskriptif,
                'latitude' => $wilayah->latitude,
                'longitude' => $wilayah->longitude,
                'kondisi_listrik' => $wilayah->kondisi_listrik,
                // Data ini hanya menunjukkan jumlah KK terdampak, bukan target/capaian terlayani.
                'kk_terdampak' => $wilayah->jumlah_kk_terdampak,
                'latest_final' => $latest ? $this->present($latest) : null,
                'draft_count' => (int) ($drafts->get($wilayah->id)->draft_count ?? 0),
            ];
        });
        return response()->json($regions);
    }

    public function show(Request $request, Wilayah $wilayah)
    {
        $records = ProgresElektrifikasi::query()->with('pencatat:id,name')
            ->where('wilayah_id', $wilayah->id)
            ->where(fn ($query) => $query->where('status', 'final')
                ->orWhere(fn ($own) => $own->where('status', 'draft')->where('dicatat_oleh', $request->user()->id)))
            ->orderByDesc('tanggal_progres')->orderByDesc('id')->get();
        return response()->json([
            'wilayah' => [
                'id' => $wilayah->id, 'nama' => $wilayah->nama_wilayah, 'alamat' => $wilayah->alamat_deskriptif,
                'latitude' => $wilayah->latitude, 'longitude' => $wilayah->longitude,
                'kondisi_listrik' => $wilayah->kondisi_listrik, 'kk_terdampak' => $wilayah->jumlah_kk_terdampak,
            ],
            'catatan' => $records->map(fn ($record) => $this->present($record))->values(),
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
        return response()->json(['message' => 'Draf progres disimpan.', 'progres' => $this->present($record)], 201);
    }

    public function update(SaveProgresElektrifikasiRequest $request, ProgresElektrifikasi $progres)
    {
        $this->authorizeDraft($request, $progres);
        $input = $request->validated();
        abort_unless((int) $input['wilayah_id'] === (int) $progres->wilayah_id, 422, 'Wilayah draf tidak dapat diganti.');
        $this->assertSubmissionMatchesRegion($input['pengajuan_id'] ?? null, (int) $progres->wilayah_id);
        $progres->fill($this->draftPayload($input))->save();
        return response()->json(['message' => 'Draf progres diperbarui.', 'progres' => $this->present($progres->fresh())]);
    }

    public function finalize(Request $request, ProgresElektrifikasi $progres)
    {
        $this->authorizeDraft($request, $progres);
        $errors = [];
        foreach ([
            'tahap' => 'tahap_progres',
            'tanggal_progres' => 'tanggal_progres',
            'capaian_kk' => 'capaian_kk',
        ] as $field => $column) {
            if ($progres->{$column} === null || $progres->{$column} === '') {
                $errors[$field] = 'Lengkapi data ini sebelum finalisasi.';
            }
        }
        if ($errors !== []) throw ValidationException::withMessages($errors);

        DB::transaction(function () use ($request, $progres) {
            Wilayah::query()->whereKey($progres->wilayah_id)->lockForUpdate()->firstOrFail();
            $fresh = ProgresElektrifikasi::query()->whereKey($progres->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->status === 'draft' && (int) $fresh->dicatat_oleh === (int) $request->user()->id, 403);
            $this->assertSubmissionMatchesRegion($fresh->pengajuan_id, (int) $fresh->wilayah_id);
            $previous = ProgresElektrifikasi::query()->where('wilayah_id', $fresh->wilayah_id)->where('status', 'final')
                ->orderByDesc('tanggal_progres')->orderByDesc('id')->lockForUpdate()->first();
            if ($previous && $fresh->dikoreksi_dari_id === null) {
                if (self::TAHAP[$fresh->tahap_progres] < self::TAHAP[$previous->tahap_progres]) {
                    throw ValidationException::withMessages(['tahap' => 'Tahap final tidak boleh mundur dari catatan final terbaru.']);
                }
                if ($fresh->capaian_kk < $previous->capaian_kk) {
                    throw ValidationException::withMessages(['capaian_kk' => 'Capaian KK kumulatif tidak boleh lebih rendah dari catatan final terbaru.']);
                }
            }
            if ($fresh->dikoreksi_dari_id !== null && trim((string) $fresh->alasan_koreksi) === '') {
                throw ValidationException::withMessages(['alasan_koreksi' => 'Alasan koreksi wajib diisi.']);
            }
            $fresh->status = 'final';
            $fresh->finalized_by = $request->user()->id;
            $fresh->finalized_at = now();
            $fresh->save();
        });
        return response()->json(['message' => 'Catatan progres difinalkan.', 'progres' => $this->present($progres->fresh())]);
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
        $record = ProgresElektrifikasi::create($this->draftPayload($input + [
            'tahap' => $progres->tahap_progres, 'tanggal_progres' => $progres->tanggal_progres?->toDateString(),
            'capaian_kk' => $progres->capaian_kk, 'keterangan' => $progres->catatan_progres,
        ]) + [
            'pengajuan_id' => $input['pengajuan_id'] ?? $progres->pengajuan_id,
            'status' => 'draft', 'dicatat_oleh' => $request->user()->id,
            'dikoreksi_dari_id' => $progres->id, 'alasan_koreksi' => $reason,
        ]);
        return response()->json(['message' => 'Draf koreksi dibuat. Catatan final lama tetap tersimpan.', 'progres' => $this->present($record)], 201);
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

    private function present(ProgresElektrifikasi $record): array
    {
        return [
            'id' => $record->id, 'wilayah_id' => $record->wilayah_id, 'pengajuan_id' => $record->pengajuan_id,
            'tahap' => $record->tahap_progres, 'tanggal_progres' => $record->tanggal_progres?->toDateString(),
            'capaian_kk' => $record->capaian_kk, 'keterangan' => $record->catatan_progres,
            'status' => $record->status, 'dicatat_oleh' => $record->dicatat_oleh,
            'pencatat' => $record->relationLoaded('pencatat') ? $record->pencatat?->name : null,
            'finalized_at' => $record->finalized_at?->toIso8601String(),
            'dikoreksi_dari_id' => $record->dikoreksi_dari_id, 'alasan_koreksi' => $record->alasan_koreksi,
        ];
    }
}
