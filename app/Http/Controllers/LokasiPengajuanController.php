<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveLokasiPengajuanRequest;
use App\Models\LokasiPengajuan;
use App\Models\PengajuanPlts;
use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use App\Services\Pengajuan\SubmissionRegion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LokasiPengajuanController extends Controller
{
    public function edit(Request $request, LocationCatalog $catalog)
    {
        $draft = PengajuanPlts::with(['lokasi', 'bukti'])->where('user_id', $request->user()->id)
            ->where('status_terkini', 'draft')->latest('id')->first();
        $values = $this->locationValues($draft?->lokasi, $catalog);
        $villages = is_string($values['kabupaten']) ? $catalog->villages($values['kabupaten']) : [];

        return response()->view('pengajuan.lokasi', compact('draft', 'values', 'villages') + ['districts' => $catalog->districts()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function administration(Request $request, LocationCatalog $catalog)
    {
        $input = $request->validate(['kabupaten' => ['required', Rule::in(array_keys($catalog->districts()))]]);

        return response()->json(['villages' => $catalog->villages($input['kabupaten'])]);
    }

    public function store(SaveLokasiPengajuanRequest $request, LocationCatalog $catalog, SubmissionRegion $regions)
    {
        $input = $request->validated();
        DB::transaction(function () use ($request, $input, $catalog, $regions) {
            $draft = $this->lockedDraft($request->user()->id, $input['draft_id'] ?? null);
            $village = $catalog->selection($input['kabupaten'], $input['kecamatan'], $input['desa']);
            $draft->wilayah_id = $regions->fromCode($village['code']);
            $draft->ringkasan_pengajuan = Str::limit('Lokasi '.$village['name'].', '.$catalog->districts()[$input['kabupaten']], 255, '');
            $draft->save();
            $draft->lokasi()->updateOrCreate([], [
                'alamat_deskriptif' => $catalog->address($input),
                'latitude' => $input['latitude'] ?? null, 'longitude' => $input['longitude'] ?? null,
            ]);
        });

        return redirect()->route($request->input('action') === 'continue' ? 'pengajuan.bukti' : 'pengajuan.lokasi')
            ->with('location_saved', 'Draft lokasi berhasil disimpan.');
    }

    private function lockedDraft(int $userId, mixed $draftId): PengajuanPlts
    {
        // Satu draft lokasi aktif per akun. Kunci akun mencegah duplikasi saat
        // dua permintaan pertama diterima bersamaan atau tombol diklik ulang.
        User::whereKey($userId)->lockForUpdate()->firstOrFail();
        $query = PengajuanPlts::where('user_id', $userId)->lockForUpdate();
        if (! empty($draftId)) {
            $draft = $query->whereKey($draftId)->firstOrFail();
            abort_unless($draft->status_terkini === 'draft', 409, 'Pengajuan ini sudah bukan draft. Muat ulang halaman.');
        } else {
            $draft = $query->where('status_terkini', 'draft')->latest('id')->first();
        }

        return $draft ?? PengajuanPlts::newDraft($userId);
    }

    private function locationValues(?LokasiPengajuan $location, LocationCatalog $catalog): array
    {
        $values = $location ? $catalog->addressFields($location->alamat_deskriptif) : [];
        $values += ['kabupaten' => '', 'kecamatan' => '', 'desa' => '', 'alamat' => ''];
        $values += ['latitude' => $location?->latitude ?? '', 'longitude' => $location?->longitude ?? ''];
        foreach (array_keys($values) as $field) {
            $value = old($field, $values[$field]);
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        return $values;
    }
}
