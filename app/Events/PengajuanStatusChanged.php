<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class PengajuanStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly int $pengajuanId,
        public readonly int $historyId,
        public readonly string $previousStatus,
        public readonly string $newStatus,
    ) {}
}
