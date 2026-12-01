<?php

namespace App\Services\Pengajuan;

use App\Models\NotifikasiStatusPengajuan;
use Illuminate\Support\Facades\DB;

class StatusNotificationRecorder
{
    public function record(int $historyId, ?int $pengajuanId = null): ?NotifikasiStatusPengajuan
    {
        $submission = DB::table('riwayat_status_pengajuan as riwayat')
            ->join('pengajuan_plts as pengajuan', 'pengajuan.id', '=', 'riwayat.pengajuan_id')
            ->where('riwayat.id', $historyId)
            ->where('riwayat.jenis_tindakan', 'tindak_lanjut')
            ->when($pengajuanId !== null, fn ($query) => $query->where('pengajuan.id', $pengajuanId))
            ->whereNotNull('pengajuan.user_id')->first(['pengajuan.id', 'pengajuan.user_id']);

        if ($submission === null) {
            return null;
        }

        // Termasuk entri yang disembunyikan agar retry tidak mengembalikannya.
        return NotifikasiStatusPengajuan::firstOrCreate([
            'riwayat_status_id' => $historyId,
        ], [
            'user_id' => $submission->user_id,
            'pengajuan_id' => $submission->id,
            'jenis' => 'perubahan_status',
            'pesan' => 'Status pengajuan Anda berubah.',
        ]);
    }
}
