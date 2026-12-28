<?php

namespace App\Http\Controllers;

use App\Models\NotifikasiStatusPengajuan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class NotifikasiStatusController extends Controller
{
    public function index(Request $request)
    {
        $inbox = NotifikasiStatusPengajuan::kotakMasuk($request->user()->id);
        $stats = (clone $inbox)->join('pengajuan_plts as pengajuan', 'pengajuan.id', '=', 'notifikasi.pengajuan_id')
            ->selectRaw('COUNT(*) AS total')
            ->selectSub((clone $inbox)->whereNull('dibaca_pada')->selectRaw('COUNT(*)'), 'unread')->first();
        $unread = (int) $stats->unread;
        $notifications = $this->details($inbox)->orderByDesc('waktu_perubahan')
            ->orderByDesc('notifikasi.id')->paginate(15, total: (int) $stats->total);

        return response()->view('notifikasi.index', compact('notifications', 'unread'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $notifikasi)
    {
        $inbox = NotifikasiStatusPengajuan::kotakMasuk($request->user()->id);
        $notification = $this->details(clone $inbox)->whereKey($notifikasi)
            ->selectSub($inbox->whereNull('dibaca_pada')->selectRaw('COUNT(*)'), 'unread_count')->firstOrFail();
        $unread = (int) $notification->unread_count;

        return response()->view('notifikasi.show', compact('notification', 'unread'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function markRead(Request $request, int $notifikasi)
    {
        $notification = NotifikasiStatusPengajuan::kotakMasuk($request->user()->id)->findOrFail($notifikasi);
        NotifikasiStatusPengajuan::kotakMasuk($request->user()->id)->whereKey($notification->id)
            ->whereNull('dibaca_pada')->update(['dibaca_pada' => now()]);

        return redirect()->route('notifikasi.show', $notifikasi);
    }

    public function destroy(Request $request, int $notifikasi)
    {
        $removed = NotifikasiStatusPengajuan::kotakMasuk($request->user()->id)->whereKey($notifikasi)
            ->update(['dihapus_pada' => now()]);
        abort_unless($removed === 1, 404);

        return redirect()->route('notifikasi.index')->with('status', 'Notifikasi dihapus.');
    }

    private function details(Builder $query): Builder
    {
        return $query->leftJoin('riwayat_status_pengajuan as riwayat', 'riwayat.id', '=', 'notifikasi.riwayat_status_id')
            ->join('pengajuan_plts as pengajuan', 'pengajuan.id', '=', 'notifikasi.pengajuan_id')
            ->select('notifikasi.id', 'notifikasi.dibaca_pada', 'notifikasi.riwayat_status_id', 'notifikasi.pesan',
                'notifikasi.pengajuan_id', 'pengajuan.nomor_tiket', 'riwayat.status_baru', 'riwayat.created_at as waktu_perubahan');
    }
}
