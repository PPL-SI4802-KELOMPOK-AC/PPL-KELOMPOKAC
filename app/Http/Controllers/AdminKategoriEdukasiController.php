<?php

namespace App\Http\Controllers;

use App\Models\KategoriEdukasi;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminKategoriEdukasiController extends Controller
{
    public function index(): View
    {
        $kategori = KategoriEdukasi::query()
            ->withCount('artikel')
            ->orderBy('nama')
            ->orderBy('id')
            ->paginate(10);

        return view('admin.kategori-edukasi.index', ['kategori' => $kategori]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->simpanKategori($request, new KategoriEdukasi);

        return redirect()->route('admin.kategori-edukasi.index')
            ->with('notice', 'Kategori edukasi berhasil ditambahkan.');
    }

    public function edit(KategoriEdukasi $kategori): View
    {
        return view('admin.kategori-edukasi.edit', ['kategori' => $kategori]);
    }

    public function update(Request $request, KategoriEdukasi $kategori): RedirectResponse
    {
        $this->simpanKategori($request, $kategori);

        return redirect()->route('admin.kategori-edukasi.index')
            ->with('notice', 'Kategori edukasi berhasil diperbarui.');
    }

    public function destroy(KategoriEdukasi $kategori): RedirectResponse
    {
        $redirect = redirect()->route('admin.kategori-edukasi.index');
        $pesanKategoriDipakai = 'Kategori tidak dapat dihapus karena masih digunakan oleh artikel.';

        if ($kategori->artikel()->exists()) {
            return $redirect->with('notice', $pesanKategoriDipakai);
        }

        try {
            $kategori->delete();
        } catch (QueryException $exception) {
            $kategoriDipakai = $this->categoryInUse($exception, $kategori);

            if (! $kategoriDipakai) {
                throw $exception;
            }

            return $redirect->with('notice', $pesanKategoriDipakai);
        }

        return $redirect->with('notice', 'Kategori edukasi berhasil dihapus.');
    }

    private function simpanKategori(Request $request, KategoriEdukasi $kategori): void
    {
        $nama = $request->input('nama');
        $input = Validator::make(
            ['nama' => is_string($nama) ? Str::trim($nama) : $nama],
            ['nama' => ['bail', 'required', 'string', 'max:255']],
        )->validate();

        $pesanDuplikat = 'Nama kategori sudah digunakan.';
        $kategori->setName($input['nama']);
        if ($kategori->hasDuplicateName()) {
            throw ValidationException::withMessages(['nama' => $pesanDuplikat]);
        }

        try {
            $kategori->save();
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getPrevious()?->getMessage() ?? '';
            if (! Str::endsWith($message, [
                "for key 'kategori_edukasi_nama_kunci_unique'",
                ".kategori_edukasi_nama_kunci_unique'",
                'UNIQUE constraint failed: kategori_edukasi.nama_kunci',
            ])) {
                throw $exception;
            }

            throw ValidationException::withMessages(['nama' => $pesanDuplikat]);
        }
    }

    private function categoryInUse(QueryException $exception, KategoriEdukasi $kategori): bool
    {
        $message = $exception->getPrevious()?->getMessage() ?? '';

        $error = $exception->errorInfo ?? [];

        return match ($kategori->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => (int) ($error[1] ?? 0) === 1451
                && Str::contains($message, 'CONSTRAINT `artikel_kategori_id_foreign`'),
            // SQLite tidak menyebutkan nama foreign key pada pesan error.
            'sqlite' => (
                ($error[0] ?? null) === '23000'
                || (($error[0] ?? null) === 'HY000' && (int) ($error[1] ?? 0) === 1811)
            )
                && Str::endsWith($message, 'FOREIGN KEY constraint failed')
                && $kategori->artikel()->useWritePdo()->exists(),
            default => false,
        };
    }
}
