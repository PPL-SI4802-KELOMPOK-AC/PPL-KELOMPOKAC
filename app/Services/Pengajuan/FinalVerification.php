<?php

namespace App\Services\Pengajuan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinalVerification
{
    public const SUPPORTS_CONTINUATION = 'continue';

    public const SUPPORTS_REJECTION = 'reject';

    public function outcomeFor(int $pengajuanId): ?string
    {
        return $this->outcomesFor([$pengajuanId])->get($pengajuanId);
    }

    /** @return Collection<int, string|null> */
    public function outcomesFor(array $pengajuanIds): Collection
    {
        return DB::table('verification_results')
            ->whereIn('pengajuan_id', $pengajuanIds)
            ->where('is_final', true)
            ->pluck('outcome', 'pengajuan_id')
            ->map(fn ($outcome) => match ($outcome) {
                'layak' => self::SUPPORTS_CONTINUATION,
                'tidak_layak' => self::SUPPORTS_REJECTION,
                default => null,
            });
    }
}
