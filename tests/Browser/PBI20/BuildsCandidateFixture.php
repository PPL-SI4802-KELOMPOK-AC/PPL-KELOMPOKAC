<?php

namespace Tests\Browser\PBI20;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Services\Pengajuan\LocationCatalog;
use Tests\Integration\TiDB\TiDbTestTarget;

trait BuildsCandidateFixture
{
    use TracksCandidateFixture;

    private array $pbi20RegionAliases = [];

    private array $pbi20RegionMetadata = [];

    private array $pbi20ReservedRegionIds = [];

    private bool $pbi20ActorClaimed = false;
    private array $catalogRows = [];

    protected function user(string $role = 'pemerintah', bool $active = true): User
    {
        if ($role === 'pemerintah' && $active && ! $this->pbi20ActorClaimed) {
            $this->pbi20ActorClaimed = true;

            return User::query()->findOrFail(TiDbTestTarget::guiActorId());
        }
        $token = $this->fixtureToken.'-'.Str::upper(Str::random(6));
        $id = DB::table('users')->insertGetId([
            'name' => $token,
            'email' => strtolower($token).'@example.test',
            'password' => Hash::make(Str::random(48)),
            'role' => $role,
            'is_active' => $active,
        ]);
        $this->ownedUsers[] = (int) $id;

        return User::query()->findOrFail($id);
    }

    protected function region(string $code): int
    {
        if (isset($this->pbi20RegionAliases[$code])) {
            return $this->pbi20RegionAliases[$code];
        }
        $district = preg_match('/\A(\d{2})\.(\d{2})\.(\d{2})\.\d{4}\z/', $code, $match)
            ? $match[1].$match[2] : null;
        $subdistrict = $this->catalogByCode()[$code]['subdistrict'] ?? null;
        try {
            $fixture = $this->createCatalogRegion($district, $subdistrict, $district === null ? null : $code);
        } catch (\RuntimeException $exception) {
            // Requested codes are preferences for authentic master rows, not
            // prerequisites. Shared TiDB may already use every free village
            // in that subdistrict, so fall back to another free catalog row.
            if ($district === null) {
                throw $exception;
            }
            $fixture = $this->createCatalogRegion();
        }
        $this->pbi20RegionAliases[$code] = $fixture['id'];
        $this->pbi20RegionMetadata[$code] = $fixture;

        return $fixture['id'];
    }

    protected function fixtureRegionId(string $code): ?int
    {
        return $this->pbi20RegionAliases[$code] ?? null;
    }

    protected function fixtureRegionMetadata(string $code): ?array
    {
        return $this->pbi20RegionMetadata[$code] ?? null;
    }

    protected function createCatalogRegion(
        ?string $districtCode = null,
        ?string $subdistrict = null,
        ?string $exactCode = null,
    ): array
    {
        $catalogRows = $this->catalogByCode();

        $query = $this->unusedMasterVillages();
        $available = [];
        foreach ($query as $row) {
            $metadata = $catalogRows[$row->kode_referensi] ?? null;
            if ($metadata === null || ($districtCode !== null && $metadata['district_code'] !== $districtCode)
                || ($subdistrict !== null && $metadata['subdistrict'] !== $subdistrict)) {
                continue;
            }

            $available[] = [
                'id' => (int) $row->id, 'code' => $row->kode_referensi,
                'name' => $row->nama_wilayah, ...$metadata,
            ];
        }
        if ($exactCode !== null) {
            $exact = array_values(array_filter($available, fn (array $row) => $row['code'] === $exactCode));
            if ($exact !== []) {
                $available = $exact;
            }
        }
        if ($available === []) {
            throw new \RuntimeException('No unused authentic master village is available for this PBI-20 fixture; master data was left unchanged.');
        }
        $fixture = $available[0];
        $this->pbi20ReservedRegionIds[] = $fixture['id'];

        return $fixture;
    }

    protected function searchFixture(): array
    {
        $catalog = $this->catalogByCode();
        $rows = DB::table('wilayah as w')->leftJoin('kandidat_prioritas as k', 'k.wilayah_id', '=', 'w.id')
            ->orderBy('w.nama_wilayah')->orderBy('w.id')
            ->get(['w.id', 'w.nama_wilayah', 'w.kode_referensi', 'k.id as candidate_id'])
            ->map(fn ($row) => [
                'id' => (int) $row->id, 'name' => $row->nama_wilayah, 'code' => $row->kode_referensi,
                'candidate_id' => $row->candidate_id,
                ...($catalog[$row->kode_referensi] ?? ['district_code' => null, 'kabupaten' => null, 'subdistrict' => null]),
            ]);
        $firstPage = static fn (string $term) => $rows->filter(fn (array $row) =>
            mb_stripos($row['name'], $term) !== false
            || mb_stripos($row['kabupaten'] ?? '', $term) !== false
            || mb_stripos($row['subdistrict'] ?? '', $term) !== false)->take(20);
        foreach ($rows as $first) {
            if (! $first['candidate_id'] || $first['kabupaten'] === null || str_starts_with($first['kabupaten'], 'Kota ')) {
                continue;
            }
            $district = $firstPage($first['kabupaten']);
            $subdistrict = $firstPage($first['subdistrict']);
            if (! $district->contains('id', $first['id']) || ! $subdistrict->contains('id', $first['id'])) {
                continue;
            }
            $duplicate = $subdistrict->first(fn (array $row) => $row['id'] !== $first['id']
                && $row['district_code'] === $first['district_code'] && $row['subdistrict'] === $first['subdistrict']);
            $free = $district->first(fn (array $row) => $row['candidate_id'] === null
                && $row['district_code'] === $first['district_code'] && $row['id'] !== ($duplicate['id'] ?? null));
            $city = $rows->first(fn (array $row) => str_starts_with($row['kabupaten'] ?? '', 'Kota ')
                && ! $district->contains('name', $row['name']) && $firstPage($row['kabupaten'])->contains('id', $row['id']));
            if ($duplicate && $free && $city) {
                return [$first, $duplicate, $free, $city];
            }
        }
        throw new \RuntimeException('No authentic candidate and free region match the search scenario on the first pages.');
    }

    private function catalogByCode(): array
    {
        if ($this->catalogRows === []) {
            $catalog = app(LocationCatalog::class);
            foreach ($catalog->districts() as $district => $kabupaten) {
                foreach ($catalog->villages((string) $district) as $village) {
                    $this->catalogRows[$village['code']] = [
                        'district_code' => (string) $district,
                        'kabupaten' => $kabupaten,
                        'subdistrict' => $village['subdistrict'],
                    ];
                }
            }
        }
        return $this->catalogRows;
    }

    private function unusedMasterVillages(): \Illuminate\Support\Collection
    {
        return DB::table('wilayah as w')->leftJoin('kandidat_prioritas as k', 'k.wilayah_id', '=', 'w.id')
            ->whereNull('k.id')->where('w.tingkat_wilayah', 'desa_kelurahan')
            ->whereNotExists(
                fn ($subquery) => $subquery->selectRaw('1')->from('pengajuan_plts as p')->whereColumn('p.wilayah_id', 'w.id')
            )
            ->when($this->pbi20ReservedRegionIds !== [], fn ($query) => $query->whereNotIn('w.id', $this->pbi20ReservedRegionIds))
            ->orderBy('w.id')->get(['w.id', 'w.kode_referensi', 'w.nama_wilayah']);
    }

    protected function submission(?int $region, string $status = 'diajukan', ?string $ticket = null): int
    {
        $actorId = (int) TiDbTestTarget::guiActorId();

        $created = now()->setDate(2026, 12, 1)->setTime(10, 0);
        $id = DB::table('pengajuan_plts')->insertGetId([
            'nomor_tiket' => ($ticket ?? 'AUTO-TC-PBI20').'-'.Str::upper(Str::random(12)),
            'user_id' => $actorId,
            'wilayah_id' => $region,
            'ringkasan_pengajuan' => $this->fixtureToken.' '.$status,
            'status_terkini' => $status,
            'status_diperbarui_pada' => $created,
        ]);
        $this->ownedSubmissions[] = (int) $id;
        if ($status !== 'draft') {
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $id, 'diubah_oleh' => $actorId, 'jenis_tindakan' => 'pengajuan_baru',
                'status_baru' => 'diajukan', 'created_at' => $created,
            ]);
        }

        return $id;
    }

    protected function candidate(string $code): int
    {
        return $this->candidateForRegion($this->region($code));
    }

    protected function candidateForRegion(int $region): int
    {
        $id = (int) $this->postJson(self::URL, ['wilayah_id' => $region])->assertCreated()->json('id');
        $this->ownedCandidates[] = $id;
        return $id;
    }

    private function actingOfficer(): User
    {
        $actor = $this->user();
        $this->actingAs($actor);

        return $actor;
    }
}
