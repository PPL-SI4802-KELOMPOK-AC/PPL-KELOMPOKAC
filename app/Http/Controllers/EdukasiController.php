<?php

namespace App\Http\Controllers;

use App\Models\Artikel;
use Illuminate\Contracts\View\View;

class EdukasiController extends Controller
{
    public function index(): View
    {
        $artikel = Artikel::query()
            ->where('status', 'terbit')
            ->latest('waktu_terbit')
            ->latest('id')
            ->paginate(10);

        return view('edukasi.index', ['artikel' => $artikel]);
    }

    public function show(string $slug): View
    {
        $artikel = Artikel::query()
            ->where('slug', $slug)
            ->where('status', 'terbit')
            ->with('penulis:id,name')
            ->firstOrFail();

        return view('edukasi.show', ['artikel' => $artikel]);
    }
}
