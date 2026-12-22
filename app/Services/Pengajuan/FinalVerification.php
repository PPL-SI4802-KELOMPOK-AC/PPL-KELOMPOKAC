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

    public function finalResult(int $pengajuanId, bool $lock = false): ?object
    {
        $query = DB::table('verification_results')->where('pengajuan_id', $pengajuanId)->where('is_final', true);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first(['id', 'outcome']);
    }

    public function decision(?string $outcome): ?string
    {
        return match ($outcome) {
            'layak' => self::SUPPORTS_CONTINUATION,
            'tidak_layak' => self::SUPPORTS_REJECTION,
            default => null,
        };
    }

    /** @return Collection<int, string|null> */
    public function outcomesFor(array $pengajuanIds): Collection
    {
        return DB::table('verification_results')
            ->whereIn('pengajuan_id', $pengajuanIds)
            ->where('is_final', true)
            ->pluck('outcome', 'pengajuan_id')
            ->map(fn ($outcome) => $this->decision($outcome));
    }
}
