<?php

namespace App\Http\Controllers;

use App\Models\Artikel;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminArtikelController extends Controller
{
    public function index(): View
    {
        $artikel = Artikel::query()
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.artikel.index', ['artikel' => $artikel]);
    }

    public function preview(Artikel $artikel): View
    {
        $artikel->loadMissing('penulis');

        return view('admin.artikel.preview', ['artikel' => $artikel]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validateContent($request);

        $slug = Str::slug($input['judul']);
        $pesanSlugDuplikat = 'Slug sudah digunakan. Ubah judul untuk menghasilkan slug yang berbeda.';

        Validator::make(['slug' => $slug], [
            'slug' => ['bail', 'required', 'string', 'max:255', Rule::unique(Artikel::class, 'slug')],
        ], [
            'slug.required' => 'Judul tidak menghasilkan slug. Gunakan judul yang memuat huruf atau angka.',
            'slug.max' => 'Slug maksimal 255 karakter. Persingkat judul artikel.',
            'slug.unique' => $pesanSlugDuplikat,
        ])->validate();

        $artikel = new Artikel($input + ['slug' => $slug]);
        $artikel->penulis()->associate($request->user());

        try {
            $artikel->save();
        } catch (UniqueConstraintViolationException $exception) {
            if (! Str::contains($exception->getPrevious()->getMessage(), [
                'artikel_slug_unique',
                'UNIQUE constraint failed: artikel.slug',
            ])) {
                throw $exception;
            }

            throw ValidationException::withMessages(['slug' => $pesanSlugDuplikat]);
        }

        return back()->with('notice', 'Draf artikel berhasil disimpan.');
    }

    public function edit(Artikel $artikel): View
    {
        return view('admin.artikel.edit', ['artikel' => $artikel]);
    }

    public function update(Request $request, Artikel $artikel): RedirectResponse
    {
        $input = $this->validateContent($request);

        if (array_key_exists('ringkasan', $input) && blank($input['ringkasan'])) {
            $input['ringkasan'] = null;
        }

        $artikel->update($input);

        return back()->with('notice', 'Perubahan artikel berhasil disimpan.');
    }

    public function publish(Artikel $artikel): RedirectResponse
    {
        $connection = $artikel->getConnection();
        $updated = $artikel->newQuery()
            ->whereKey($artikel->getKey())
            ->where('status', 'draft')
            ->update([
                'status' => 'terbit',
                'waktu_terbit' => $connection->raw('CURRENT_TIMESTAMP'),
                'waktu_terbit_pertama' => $connection->raw('COALESCE(waktu_terbit_pertama, CURRENT_TIMESTAMP)'),
            ]);

        if ($updated !== 1) {
            return back()->with('notice', 'Artikel sudah terbit atau tidak lagi tersedia.');
        }

        return back()->with('notice', 'Artikel berhasil diterbitkan.');
    }

    public function unpublish(Artikel $artikel): RedirectResponse
    {
        $updated = $artikel->newQuery()
            ->whereKey($artikel->getKey())
            ->where('status', 'terbit')
            ->update([
                'status' => 'draft',
                'waktu_terbit' => null,
            ]);

        if ($updated !== 1) {
            return back()->with('notice', 'Artikel tidak sedang terbit atau tidak lagi tersedia.');
        }

        return back()->with('notice', 'Artikel berhasil ditarik dari publikasi.');
    }

    public function destroy(Artikel $artikel): RedirectResponse
    {
        $deleted = $artikel->newQuery()
            ->whereKey($artikel->getKey())
            ->where('status', 'draft')
            ->whereNull('waktu_terbit_pertama')
            ->delete();

        $notice = $deleted === 1
            ? 'Draf artikel berhasil dihapus.'
            : 'Draf tidak dapat dihapus. Hanya draf yang belum pernah terbit dan masih tersedia yang bisa dihapus.';

        return redirect()->route('admin.artikel.index')->with('notice', $notice);
    }

    private function validateContent(Request $request): array
    {
        return $request->validate([
            'judul' => ['bail', 'required', 'string', 'max:255'],
            'isi' => ['bail', 'required', 'string'],
            'ringkasan' => ['nullable', 'string'],
        ], [
            'judul.required' => 'Judul artikel wajib diisi.',
            'judul.string' => 'Judul artikel harus berupa teks.',
            'judul.max' => 'Judul artikel maksimal 255 karakter.',
            'isi.required' => 'Isi artikel wajib diisi.',
            'isi.string' => 'Isi artikel harus berupa teks.',
            'ringkasan.string' => 'Ringkasan artikel harus berupa teks.',
        ]);
    }
}
