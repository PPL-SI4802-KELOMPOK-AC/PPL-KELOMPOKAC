<?php

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EdukasiController extends Controller
{
    public function index(Request $request): View
    {
        $kategori = $request->query('kategori');
        $kategoriTerpilih = null;

        if ($kategori !== null && $kategori !== '') {
            abort_unless(is_string($kategori) || is_int($kategori), 404);

            $kategoriTerpilih = filter_var($kategori, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($kategoriTerpilih === false, 404);
        }

        $daftarKategori = KategoriEdukasi::query()
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nama']);
        abort_if($kategoriTerpilih !== null && ! $daftarKategori->contains($kategoriTerpilih), 404);

        $artikel = Artikel::query()
            ->where('status', 'terbit')
            ->when($kategoriTerpilih !== null, fn ($query) => $query->where('kategori_id', $kategoriTerpilih))
            ->latest('waktu_terbit')
            ->latest('id')
            ->paginate(10)
            ->appends($kategoriTerpilih === null ? [] : ['kategori' => $kategoriTerpilih]);

        return view('edukasi.index', [
            'artikel' => $artikel,
            'daftarKategori' => $daftarKategori,
            'kategoriTerpilih' => $kategoriTerpilih,
        ]);
    }

    public function show(string $slug): View
    {
        $artikel = Artikel::query()
            ->where('slug', $slug)
            ->where('status', 'terbit')
            ->with(['penulis:id,name', 'kategori:id,nama'])
            ->firstOrFail();

        return view('edukasi.show', ['artikel' => $artikel]);
    }
}
