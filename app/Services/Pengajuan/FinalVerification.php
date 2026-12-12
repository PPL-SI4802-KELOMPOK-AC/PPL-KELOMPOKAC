<?php

namespace App\Services\Pengajuan;

use Illuminate\Support\Facades\DB;

class FinalVerification
{
    public const SUPPORTS_CONTINUATION = 'continue';

    public const SUPPORTS_REJECTION = 'reject';

    public function outcomeFor(int $pengajuanId): ?string
    {
        $outcome = DB::table('verification_results')->where('pengajuan_id', $pengajuanId)
            ->where('is_final', true)->value('outcome');

        return match ($outcome) {
            'layak' => self::SUPPORTS_CONTINUATION,
            'tidak_layak' => self::SUPPORTS_REJECTION,
            default => null,
        };
    }
}
