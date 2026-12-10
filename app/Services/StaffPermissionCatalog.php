<?php

namespace App\Services;

use Illuminate\Support\Str;

final class StaffPermissionCatalog
{
    // Nama kode sementara untuk koordinasi PBI-24.
    public const FOLLOW_UP = 'tindak-lanjut.manage';

    public const ITEMS = [
        'dashboard.view' => ['module' => 'Dashboard', 'label' => 'Melihat dashboard operasional', 'requires' => []],
        'wilayah.view' => ['module' => 'Data wilayah', 'label' => 'Melihat daftar dan rincian wilayah', 'requires' => []],
        'wilayah.create' => ['module' => 'Data wilayah', 'label' => 'Menambah wilayah', 'requires' => ['wilayah.view']],
        'wilayah.update' => ['module' => 'Data wilayah', 'label' => 'Memperbarui wilayah', 'requires' => ['wilayah.view']],
        'wilayah.delete' => ['module' => 'Data wilayah', 'label' => 'Menghapus wilayah', 'requires' => ['wilayah.view']],
        'progres.view' => ['module' => 'Progres elektrifikasi', 'label' => 'Melihat progres elektrifikasi', 'requires' => []],
        'progres.create' => ['module' => 'Progres elektrifikasi', 'label' => 'Membuat catatan progres', 'requires' => ['progres.view']],
        'progres.update' => ['module' => 'Progres elektrifikasi', 'label' => 'Mengubah draf progres', 'requires' => ['progres.view']],
        'progres.delete' => ['module' => 'Progres elektrifikasi', 'label' => 'Menghapus draf progres', 'requires' => ['progres.view']],
        'progres.finalize' => ['module' => 'Progres elektrifikasi', 'label' => 'Memfinalkan catatan progres', 'requires' => ['progres.view']],
        'progres.correct' => ['module' => 'Progres elektrifikasi', 'label' => 'Membuat koreksi catatan final', 'requires' => ['progres.view']],
        'laporan.view' => ['module' => 'Laporan elektrifikasi', 'label' => 'Melihat laporan dan draf milik sendiri', 'requires' => []],
        'laporan.create' => ['module' => 'Laporan elektrifikasi', 'label' => 'Membuat draf laporan', 'requires' => ['laporan.view']],
        'laporan.update' => ['module' => 'Laporan elektrifikasi', 'label' => 'Mengubah draf laporan milik sendiri', 'requires' => ['laporan.view']],
        'laporan.delete' => ['module' => 'Laporan elektrifikasi', 'label' => 'Menghapus draf laporan milik sendiri', 'requires' => ['laporan.view']],
        'antrean.view' => ['module' => 'Antrean pemeriksaan', 'label' => 'Melihat antrean dan detail pengajuan', 'requires' => []],
        'antrean.assign' => ['module' => 'Antrean pemeriksaan', 'label' => 'Menugaskan petugas pemeriksaan', 'requires' => ['antrean.view']],
        self::FOLLOW_UP => ['module' => 'Tindak lanjut', 'label' => 'Menindaklanjuti pengajuan yang ditugaskan', 'requires' => []],
        'verifikasi.view' => ['module' => 'Hasil verifikasi', 'label' => 'Melihat pekerjaan verifikasi yang ditugaskan', 'requires' => []],
        'verifikasi.manage' => ['module' => 'Hasil verifikasi', 'label' => 'Menyimpan dan memfinalkan hasil verifikasi', 'requires' => ['verifikasi.view']],
    ];

    public static function name(string $name): string
    {
        return Str::squish($name);
    }

    public static function key(string $name): string
    {
        return hash('sha256', mb_strtolower(self::name($name)));
    }
}
