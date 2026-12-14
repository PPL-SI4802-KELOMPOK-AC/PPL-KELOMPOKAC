<?php

namespace App\Services;

use App\Models\Wilayah;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PencarianWilayahKandidat
{
    public function __construct(private LocationCatalog $locations) {}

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
}
