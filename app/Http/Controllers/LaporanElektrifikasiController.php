<?php

namespace App\Http\Controllers;

use App\Models\LaporanElektrifikasi;
use App\Services\GovernmentDashboard;
use App\Services\LaporanElektrifikasiService;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LaporanElektrifikasiController extends Controller
{
    public function index(Request $request)
    {
        $drafts = $this->drafts($request);

        return view('pemerintah.laporan.index', compact('drafts'));
    }

    public function create(Request $request, LocationCatalog $catalog)
    {
        return $this->form($request, null, $catalog);
    }

    public function edit(Request $request, LaporanElektrifikasi $laporan, LocationCatalog $catalog)
    {
        $this->assertOwner($request, $laporan);

        return $this->form($request, $laporan, $catalog);
    }

    public function preview(Request $request, LocationCatalog $catalog, LaporanElektrifikasiService $reports)
    {
        $draft = null;
        if ($request->filled('draft_id')) {
            $draft = $this->drafts($request)->firstWhere('id', (int) $request->input('draft_id'));
            abort_unless($draft, 404);
        }

        $filters = $this->validated($request, $catalog);
        $preview = $reports->preview($filters);

        return view('pemerintah.laporan.preview', compact('draft', 'filters', 'preview'));
    }

    public function show(Request $request, LaporanElektrifikasi $laporan, LaporanElektrifikasiService $reports)
    {
        $this->assertOwner($request, $laporan);
        $filters = $this->filtersFromDraft($laporan);
        $preview = $reports->preview($filters);

        return view('pemerintah.laporan.show', compact('laporan', 'filters', 'preview'));
    }

    public function store(Request $request, LocationCatalog $catalog)
    {
        $input = $this->validated($request, $catalog);
        $laporan = new LaporanElektrifikasi($input);
        $laporan->user_id = $request->user()->id;
        $laporan->save();

        return redirect()->route('pemerintah.laporan.show', $laporan)->with('notice', 'Draf laporan berhasil disimpan.');
    }

    public function update(Request $request, LaporanElektrifikasi $laporan, LocationCatalog $catalog)
    {
        $this->assertOwner($request, $laporan);
        $laporan->fill($this->validated($request, $catalog))->save();

        return redirect()->route('pemerintah.laporan.show', $laporan)->with('notice', 'Draf laporan berhasil diperbarui.');
    }

    public function destroy(Request $request, LaporanElektrifikasi $laporan)
    {
        $this->assertOwner($request, $laporan);
        $laporan->delete();

        return redirect()->route('pemerintah.laporan.index')->with('notice', 'Draf laporan berhasil dihapus. Data sumber tetap tersimpan.');
    }

    private function form(Request $request, ?LaporanElektrifikasi $draft, LocationCatalog $catalog)
    {
        $districts = $catalog->districts();
        $statuses = GovernmentDashboard::STATUSES;
        $filters = $draft ? $this->filtersFromDraft($draft) : [
            'judul' => '', 'periode_awal' => '', 'periode_akhir' => '', 'kabupaten' => '', 'status_filter' => '',
        ];
        foreach (array_keys($filters) as $key) {
            if ($request->query->has($key)) {
                $filters[$key] = $request->query($key);
            }
        }

        return view('pemerintah.laporan.form', compact('draft', 'districts', 'statuses', 'filters'));
    }

    private function drafts(Request $request)
    {
        return LaporanElektrifikasi::query()->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->orderByDesc('id')->get();
    }

    private function filtersFromDraft(LaporanElektrifikasi $draft): array
    {
        return [
            'judul' => $draft->judul,
            'periode_awal' => $draft->periode_awal->toDateString(),
            'periode_akhir' => $draft->periode_akhir->toDateString(),
            'kabupaten' => blank($draft->kabupaten) ? null : (string) $draft->kabupaten,
            'status_filter' => (string) ($draft->status_filter ?? ''),
        ];
    }

    private function validated(Request $request, LocationCatalog $catalog): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'periode_awal' => ['required', 'date_format:Y-m-d'],
            'periode_akhir' => ['required', 'date_format:Y-m-d', 'after_or_equal:periode_awal'],
            'kabupaten' => ['nullable', 'string', Rule::in(array_map('strval', array_keys($catalog->districts())) )],
            'status_filter' => ['nullable', 'string', Rule::in(array_keys(GovernmentDashboard::STATUSES))],
        ], [
            'judul.required' => 'Judul laporan wajib diisi.',
            'judul.string' => 'Judul laporan harus berupa teks.',
            'judul.max' => 'Judul laporan maksimal 150 karakter.',
            'periode_awal.required' => 'Periode awal wajib diisi.',
            'periode_akhir.required' => 'Periode akhir wajib diisi.',
            'periode_awal.date_format' => 'Tanggal awal tidak valid.',
            'periode_akhir.date_format' => 'Tanggal akhir tidak valid.',
            'kabupaten.string' => 'Kabupaten/kota yang dipilih tidak valid.',
            'status_filter.string' => 'Status pengajuan yang dipilih tidak valid.',
            'periode_akhir.after_or_equal' => 'Periode akhir harus sama dengan atau setelah periode awal.',
            'kabupaten.in' => 'Kabupaten/kota yang dipilih tidak valid.',
            'status_filter.in' => 'Status pengajuan yang dipilih tidak valid.',
        ]);
    }

    private function assertOwner(Request $request, LaporanElektrifikasi $laporan): void
    {
        abort_unless((int) $laporan->user_id === (int) $request->user()->id, 404);
    }
}
