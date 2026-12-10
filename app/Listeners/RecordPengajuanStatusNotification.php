<?php

namespace App\Listeners;

use App\Events\PengajuanStatusChanged;
use App\Services\Pengajuan\StatusNotificationRecorder;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecordPengajuanStatusNotification
{
    public function __construct(private StatusNotificationRecorder $recorder) {}

    public function handle(PengajuanStatusChanged $event): void
    {
        try {
            $this->recorder->record($event->historyId, $event->pengajuanId);
        } catch (Throwable $error) {
            Log::error('Gagal mencatat notifikasi status pengajuan. Coba ulang dengan ID riwayat.', [
                'riwayat_status_id' => $event->historyId,
                'pengajuan_id' => $event->pengajuanId,
                'exception' => $error,
            ]);
        }
    }
}
