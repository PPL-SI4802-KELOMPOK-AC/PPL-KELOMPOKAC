<?php

namespace App\Services;

use App\Models\KandidatPrioritas;
use App\Models\RiwayatKandidatPrioritas;
use App\Models\Wilayah;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class KandidatPrioritasService
{
    public function __construct(private LocationCatalog $locations) {}

    public function daftar(int $page): LengthAwarePaginator
    {
        return KandidatPrioritas::with('wilayah:id,nama_wilayah,kode_referensi')
            ->orderBy('posisi')
            ->paginate(20, page: $page)
            ->through(fn (KandidatPrioritas $candidate) => [
                ...$candidate->attributesToArray(),
                'wilayah_tersedia' => $candidate->wilayah !== null,
                'nama_wilayah' => $candidate->wilayah?->nama_wilayah ?? $candidate->nama_wilayah_snapshot,
                'kode_referensi' => $candidate->wilayah ? $candidate->wilayah->kode_referensi : $candidate->kode_referensi_snapshot,
            ]);
    }

    public function cariWilayah(string $search, int $page): LengthAwarePaginator
    {
        $administration = $this->administrationByCode();
        $query = Wilayah::query()->select('id', 'nama_wilayah', 'kode_referensi')
            ->selectRaw('EXISTS (SELECT 1 FROM kandidat_prioritas WHERE kandidat_prioritas.wilayah_id = wilayah.id) AS sudah_ditambahkan')
            ->withCasts(['sudah_ditambahkan' => 'boolean']);

        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
            $codes = array_keys(array_filter($administration, fn (array $names) =>
                mb_stripos($names['kecamatan'], $search) !== false || mb_stripos($names['kabupaten'], $search) !== false));
            $query->where(fn (Builder $query) => $query
                ->whereRaw("LOWER(nama_wilayah) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereIn('kode_referensi', $codes));
        }

        return $query->orderBy('nama_wilayah')->orderBy('id')->paginate(20, page: $page)
            ->through(fn (Wilayah $region) => [
                ...$region->attributesToArray(),
                ...($administration[$region->kode_referensi] ?? ['kecamatan' => null, 'kabupaten' => null]),
            ]);
    }

    private function administrationByCode(): array
    {
        $administration = [];
        foreach ($this->locations->districts() as $district => $name) {
            foreach ($this->locations->villages((string) $district) as $village) {
                $administration[$village['code']] = ['kecamatan' => $village['subdistrict'], 'kabupaten' => $name];
            }
        }

        return $administration;
    }

    public function detail(int|string $candidate): KandidatPrioritas
    {
        return KandidatPrioritas::with('wilayah')->findOrFail($candidate);
    }

    public function tambah(int|string $region, ?string $note, int|string $actor): KandidatPrioritas
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($region, $note, $actor) {
                    $master = Wilayah::query()->whereKey($region)->lockForUpdate()->first();
                    if (! $master) {
                        throw ValidationException::withMessages(['wilayah_id' => 'Wilayah tidak tersedia.']);
                    }
                    if (KandidatPrioritas::where('wilayah_id', $region)->exists()) {
                        throw new ConflictHttpException('Wilayah sudah menjadi kandidat.');
                    }

                    $lastPosition = (int) KandidatPrioritas::max('posisi');
                    if ($lastPosition === PHP_INT_MAX) {
                        throw new ConflictHttpException('Posisi baru tidak dapat dialokasikan.');
                    }
                    $candidate = KandidatPrioritas::create([
                        'wilayah_id' => $master->getKey(),
                        'posisi' => $lastPosition + 1,
                        'catatan_pertimbangan' => $note,
                        'nama_wilayah_snapshot' => $master->nama_wilayah,
                        'kode_referensi_snapshot' => $master->kode_referensi,
                    ]);
                    $this->catat($candidate, $actor, 'ditambahkan', null, $this->snapshot($candidate));

                    return $candidate;
                }, 3);
            } catch (UniqueConstraintViolationException $exception) {
                $detail = $exception->errorInfo[2] ?? '';
                if (str_contains($detail, 'kandidat_prioritas_wilayah_id_unique') ||
                    str_contains($detail, 'kandidat_prioritas.wilayah_id')) {
                    throw new ConflictHttpException('Wilayah sudah menjadi kandidat.');
                }
                if (! str_contains($detail, 'kandidat_prioritas_posisi_unique') &&
                    ! str_contains($detail, 'kandidat_prioritas.posisi')) {
                    throw $exception;
                }
                if ($attempt === 3) {
                    throw new ConflictHttpException('Urutan berubah. Muat ulang daftar dan coba lagi.');
                }
            }
        }
    }

    public function ubahCatatan(int|string $id, ?string $note, int|string $actor): KandidatPrioritas
    {
        return DB::transaction(function () use ($id, $note, $actor) {
            $candidate = KandidatPrioritas::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($candidate);
            $candidate->catatan_pertimbangan = $note;

            if ($candidate->isDirty('catatan_pertimbangan')) {
                $candidate->save();
                $this->catat($candidate, $actor, 'catatan_diubah', $before, $this->snapshot($candidate));
            }

            return $candidate;
        }, 3);
    }

    public function pindah(int|string $id, array $move, int|string $actor): KandidatPrioritas
    {
        try {
            return DB::transaction(function () use ($id, $move, $actor) {
                $neighborId = $move['tetangga_id'];
                $position = (int) $move['posisi'];
                $neighborPosition = (int) $move['posisi_tetangga'];
                $up = $move['arah'] === 'naik';
                $message = 'Urutan berubah atau kandidat sudah di batas daftar. Muat ulang daftar.';

                if ((string) $id === (string) $neighborId || ($up ? $neighborPosition >= $position : $neighborPosition <= $position)) {
                    throw new ConflictHttpException($message);
                }

                $ids = [$id, $neighborId];
                usort($ids, static fn ($left, $right) => strlen((string) $left) <=> strlen((string) $right)
                    ?: strcmp((string) $left, (string) $right));
                $locked = [];
                foreach ($ids as $key) {
                    $locked[$key] = KandidatPrioritas::query()->whereKey($key)->lockForUpdate()->first();
                }

                $candidate = $locked[$id];
                $neighbor = $locked[$neighborId];
                if (! $candidate) {
                    abort(404, 'Kandidat tidak ditemukan.');
                }
                if (! $neighbor || $candidate->posisi !== $position || $neighbor->posisi !== $neighborPosition) {
                    throw new ConflictHttpException($message);
                }

                $actualNeighbor = KandidatPrioritas::query()
                    ->where('posisi', $up ? '<' : '>', $position)
                    ->orderBy('posisi', $up ? 'desc' : 'asc')
                    ->lockForUpdate()
                    ->first();
                if (! $actualNeighbor || (string) $actualNeighbor->getKey() !== (string) $neighbor->getKey()) {
                    throw new ConflictHttpException($message);
                }

                $before = $this->snapshot($candidate);
                $neighborBefore = $this->snapshot($neighbor);
                $candidate->update(['posisi' => -$position]);
                $neighbor->update(['posisi' => $position]);
                $candidate->update(['posisi' => $neighborPosition]);
                $this->catat($candidate, $actor, 'urutan_diubah', $before, $this->snapshot($candidate));
                $this->catat($neighbor, $actor, 'urutan_diubah', $neighborBefore, $this->snapshot($neighbor));

                return $candidate;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $detail = $exception->errorInfo[2] ?? '';
            if (str_contains($detail, 'kandidat_prioritas_posisi_unique') ||
                str_contains($detail, 'kandidat_prioritas.posisi')) {
                throw new ConflictHttpException('Urutan berubah. Muat ulang daftar dan coba lagi.');
            }

            throw $exception;
        }
    }

    public function keluarkan(int|string $id, int|string $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $candidate = KandidatPrioritas::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->catat($candidate, $actor, 'dikeluarkan', $this->snapshot($candidate), null);
            $candidate->delete();

            $remaining = KandidatPrioritas::query()->orderBy('posisi')->lockForUpdate()->get();
            if ($remaining->isNotEmpty() && $remaining->first()->posisi < 1) {
                throw new ConflictHttpException('Posisi kandidat tidak valid. Muat ulang daftar.');
            }

            // Positive unique positions can be moved down in ascending order without collisions.
            foreach ($remaining as $index => $entry) {
                $position = $index + 1;
                if ($entry->posisi === $position) {
                    continue;
                }

                $before = $this->snapshot($entry);
                $entry->update(['posisi' => $position]);
                $this->catat($entry, $actor, 'urutan_diubah', $before, $this->snapshot($entry));
            }
        }, 3);
    }

    public function riwayat(int|string|null $candidate, int $page): LengthAwarePaginator
    {
        return RiwayatKandidatPrioritas::query()
            ->when($candidate !== null, fn (Builder $query) => $query->where('kandidat_id', $candidate))
            ->orderByDesc('waktu_aktivitas')->orderByDesc('id')->paginate(20, page: $page);
    }

    private function snapshot(KandidatPrioritas $candidate): array
    {
        return $candidate->only([
            'wilayah_id', 'posisi', 'catatan_pertimbangan', 'nama_wilayah_snapshot', 'kode_referensi_snapshot',
        ]);
    }

    private function catat(KandidatPrioritas $candidate, int|string $actor, string $action, ?array $before, ?array $after): void
    {
        $candidate->riwayat()->create([
            'user_id' => $actor,
            'jenis_aktivitas' => $action,
            'waktu_aktivitas' => now(),
            'data_sebelum' => $before,
            'data_sesudah' => $after,
        ]);
    }
}
