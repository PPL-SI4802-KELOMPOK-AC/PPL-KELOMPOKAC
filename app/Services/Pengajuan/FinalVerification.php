<?php

namespace App\Services\Pengajuan;

class FinalVerification
{
    public const SUPPORTS_CONTINUATION = 'continue';

    public const SUPPORTS_REJECTION = 'reject';

    public function outcomeFor(int $pengajuanId): ?string
    {
        // PBI-14 akan menyediakan sumber hasil final. Selama belum terhubung,
        // setiap pengajuan diperlakukan sebagai belum memiliki hasil final.
        return null;
    }
}
