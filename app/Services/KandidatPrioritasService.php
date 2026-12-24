<?php

namespace App\Services;

use App\Models\KandidatPrioritas;
use App\Models\RiwayatKandidatPrioritas;
use App\Models\Wilayah;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class KandidatPrioritasService
{
    public function daftar(int $page): LengthAwarePaginator
    {
        return $this->candidatePage($page, 'wilayah:id,nama_wilayah,kode_referensi')
            ->through(fn (KandidatPrioritas $candidate) => [
                ...$candidate->attributesToArray(),
                ...$candidate->regionIdentity(),
            ]);
    }

    public function candidatePage(int $page, string $regionRelation = 'wilayah'): LengthAwarePaginator
    {
        return KandidatPrioritas::with($regionRelation)->orderBy('posisi')->paginate(20, page: $page);
    }

    public function catalog(): array
    {
        return KandidatPrioritas::with('wilayah:id,nama_wilayah,kode_referensi')->orderBy('posisi')->get()
            ->values()->map(fn (KandidatPrioritas $candidate, int $index) => [
                'id' => $candidate->getKey(),
                ...$candidate->regionIdentity(),
                'page' => intdiv($index, 20) + 1,
            ])->all();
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
                    $candidate->catat($actor, 'ditambahkan', null);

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
            $before = $candidate->snapshot();
            $candidate->catatan_pertimbangan = $note;

            if ($candidate->isDirty('catatan_pertimbangan')) {
                $candidate->save();
                $candidate->catat($actor, 'catatan_diubah', $before);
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

                [$candidate, $neighbor] = $this->lockPair($id, $neighborId);
                if (! $candidate) {
                    abort(404, 'Kandidat tidak ditemukan.');
                }
                if (! $neighbor || $candidate->posisi !== $position || $neighbor->posisi !== $neighborPosition) {
                    throw new ConflictHttpException($message);
                }

                if (! $this->isAdjacent($neighbor, $position, $up)) {
                    throw new ConflictHttpException($message);
                }

                $before = $candidate->snapshot();
                $neighborBefore = $neighbor->snapshot();
                $candidate->update(['posisi' => -$position]);
                $neighbor->update(['posisi' => $position]);
                $candidate->update(['posisi' => $neighborPosition]);
                $candidate->catat($actor, 'urutan_diubah', $before);
                $neighbor->catat($actor, 'urutan_diubah', $neighborBefore);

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
            $candidate->catat($actor, 'dikeluarkan', $candidate->snapshot());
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

                $before = $entry->snapshot();
                $entry->update(['posisi' => $position]);
                $entry->catat($actor, 'urutan_diubah', $before);
            }
        }, 3);
    }

    public function riwayat(int|string|null $candidate, int $page): LengthAwarePaginator
    {
        return RiwayatKandidatPrioritas::query()
            ->when($candidate !== null, fn (Builder $query) => $query->where('kandidat_id', $candidate))
            ->orderByDesc('waktu_aktivitas')->orderByDesc('id')->paginate(20, page: $page);
    }

    private function lockPair(int|string $id, int|string $neighborId): array
    {
        $ids = [$id, $neighborId];
        usort($ids, static fn ($left, $right) => strlen((string) $left) <=> strlen((string) $right)
            ?: strcmp((string) $left, (string) $right));
        $locked = [];
        foreach ($ids as $key) {
            $locked[$key] = KandidatPrioritas::query()->whereKey($key)->lockForUpdate()->first();
        }

        return [$locked[$id], $locked[$neighborId]];
    }

    private function isAdjacent(KandidatPrioritas $neighbor, int $position, bool $up): bool
    {
        $actualNeighbor = KandidatPrioritas::query()
            ->where('posisi', $up ? '<' : '>', $position)
            ->orderBy('posisi', $up ? 'desc' : 'asc')
            ->lockForUpdate()
            ->first();

        return $actualNeighbor && (string) $actualNeighbor->getKey() === (string) $neighbor->getKey();
    }
}
