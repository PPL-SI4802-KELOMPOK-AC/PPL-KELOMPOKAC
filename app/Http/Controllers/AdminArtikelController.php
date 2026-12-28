<?php

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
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
            ->with('kategori:id,nama')
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.artikel.index', ['artikel' => $artikel]);
    }

    public function preview(Artikel $artikel): View
    {
        $artikel->loadMissing(['penulis', 'kategori:id,nama']);

        return view('admin.artikel.preview', ['artikel' => $artikel]);
    }

    public function create(): View
    {
        return view('admin.artikel.create', ['daftarKategori' => $this->daftarKategori()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validateContent($request);
        $pesanSlugDuplikat = 'Slug sudah digunakan. Ubah judul untuk menghasilkan slug yang berbeda.';
        $slug = $this->validateSlug($input['judul'], $pesanSlugDuplikat);

        try {
            $this->storeValidatedArtikel($request, $input, $slug);
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->isDuplicateArtikelSlug($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['slug' => $pesanSlugDuplikat]);
        }

        return back()->with('notice', 'Draf artikel berhasil disimpan.');
    }

    public function edit(Artikel $artikel): View
    {
        return view('admin.artikel.edit', [
            'artikel' => $artikel,
            'daftarKategori' => $this->daftarKategori(),
        ]);
    }

    public function update(Request $request, Artikel $artikel): RedirectResponse
    {
        $input = $this->validateContent($request);

        if (array_key_exists('ringkasan', $input) && blank($input['ringkasan'])) {
            $input['ringkasan'] = null;
        }

        $kategoriValid = $this->validateKategori($request);

        $artikel->fill($input);
        $kategoriId = $kategoriValid['kategori_id'] ?? null;
        if (array_key_exists('kategori_id', $kategoriValid)) {
            $artikel->kategori_id = $kategoriId === null ? null : (int) $kategoriId;
        }

        $this->saveArtikel($artikel, $kategoriId);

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

    private function daftarKategori(): Collection
    {
        return KategoriEdukasi::query()
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nama']);
    }

    private function validateKategori(Request $request): array
    {
        $kategoriInput = $request->only('kategori_id');
        $kategoriId = $kategoriInput['kategori_id'] ?? null;
        if (is_string($kategoriId) && trim($kategoriId) === '') {
            $kategoriInput['kategori_id'] = null;
        }

        return Validator::make($kategoriInput, [
            'kategori_id' => [
                'bail', 'sometimes', 'nullable',
                is_string($kategoriId) ? 'integer' : 'integer:strict',
                Rule::exists(KategoriEdukasi::class, 'id'),
            ],
        ])->validate();
    }

    private function saveArtikel(Artikel $artikel, int|string|null $kategoriId): void
    {
        try {
            $artikel->save();
        } catch (QueryException $exception) {
            $this->handleKategoriSaveException($artikel, $kategoriId, $exception);
        }
    }

    private function validateSlug(string $judul, string $pesanSlugDuplikat): string
    {
        $slug = Str::slug($judul);
        Validator::make(['slug' => $slug], [
            'slug' => ['bail', 'required', 'string', 'max:255', Rule::unique(Artikel::class, 'slug')],
        ], [
            'slug.required' => 'Judul tidak menghasilkan slug. Gunakan judul yang memuat huruf atau angka.',
            'slug.max' => 'Slug maksimal 255 karakter. Persingkat judul artikel.',
            'slug.unique' => $pesanSlugDuplikat,
        ])->validate();

        return $slug;
    }

    private function storeValidatedArtikel(Request $request, array $input, string $slug): void
    {
        $kategoriId = $this->validateKategori($request)['kategori_id'] ?? null;
        $artikel = new Artikel($input + ['slug' => $slug]);
        $artikel->kategori_id = $kategoriId === null ? null : (int) $kategoriId;
        $artikel->penulis()->associate($request->user());
        $this->saveArtikel($artikel, $kategoriId);
    }

    private function isDuplicateArtikelSlug(UniqueConstraintViolationException $exception): bool
    {
        return Str::contains($exception->getPrevious()->getMessage(), [
            'artikel_slug_unique',
            'UNIQUE constraint failed: artikel.slug',
        ]);
    }

    private function handleKategoriSaveException(
        Artikel $artikel,
        int|string|null $kategoriId,
        QueryException $exception,
    ): never {
        if ($kategoriId === null || ! $artikel->isDirty('kategori_id')) {
            throw $exception;
        }

        if (! $this->isUnavailableKategoriReference($artikel, $kategoriId, $exception)) {
            throw $exception;
        }

        throw ValidationException::withMessages(['kategori_id' => 'Kategori yang dipilih sudah tidak tersedia.']);
    }

    private function isUnavailableKategoriReference(
        Artikel $artikel,
        int|string $kategoriId,
        QueryException $exception,
    ): bool {
        $message = $exception->getPrevious()?->getMessage() ?? '';

        return match ($artikel->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => (int) ($exception->errorInfo[1] ?? 0) === 1452
                && str_contains($message, 'CONSTRAINT `artikel_kategori_id_foreign`'),
            'sqlite' => $this->isMissingSqliteKategori($kategoriId, $exception, $message),
            default => false,
        };
    }

    private function isMissingSqliteKategori(int|string $kategoriId, QueryException $exception, string $message): bool
    {
        $foreignKeyViolation = ($exception->errorInfo[0] ?? null) === '23000'
            || (($exception->errorInfo[0] ?? null) === 'HY000' && (int) ($exception->errorInfo[1] ?? 0) === 787);

        return $foreignKeyViolation
            && str_ends_with($message, 'FOREIGN KEY constraint failed')
            && ! KategoriEdukasi::query()->useWritePdo()->whereKey($kategoriId)->exists();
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
