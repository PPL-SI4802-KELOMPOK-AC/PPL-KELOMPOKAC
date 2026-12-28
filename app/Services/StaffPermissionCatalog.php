<?php

namespace App\Services;

use Illuminate\Support\Str;

final class StaffPermissionCatalog
{
    public const FOLLOW_UP = 'tindak-lanjut.manage';

    private const WILAYAH_ACTION = ['module' => 'Data wilayah', 'requires' => ['wilayah.view']];
    private const PROGRES_ACTION = ['module' => 'Progres elektrifikasi', 'requires' => ['progres.view']];
    private const LAPORAN_ACTION = ['module' => 'Laporan elektrifikasi', 'requires' => ['laporan.view']];
    private const ANTREAN_ACTION = ['module' => 'Antrean pemeriksaan', 'requires' => ['antrean.view']];
    private const VERIFIKASI_ACTION = ['module' => 'Hasil verifikasi', 'requires' => ['verifikasi.view']];

    public const ITEMS = [
        'dashboard.view' => ['module' => 'Dashboard', 'label' => 'Melihat dashboard operasional', 'requires' => []],
        'wilayah.view' => ['module' => 'Data wilayah', 'label' => 'Melihat daftar dan rincian wilayah', 'requires' => []],
        'wilayah.create' => [...self::WILAYAH_ACTION, 'label' => 'Menambah wilayah'],
        'wilayah.update' => [...self::WILAYAH_ACTION, 'label' => 'Memperbarui wilayah'],
        'wilayah.delete' => [...self::WILAYAH_ACTION, 'label' => 'Menghapus wilayah'],
        'progres.view' => ['module' => 'Progres elektrifikasi', 'label' => 'Melihat progres elektrifikasi', 'requires' => []],
        'progres.create' => [...self::PROGRES_ACTION, 'label' => 'Membuat catatan progres'],
        'progres.update' => [...self::PROGRES_ACTION, 'label' => 'Mengubah draf progres'],
        'progres.delete' => [...self::PROGRES_ACTION, 'label' => 'Menghapus draf progres'],
        'progres.finalize' => [...self::PROGRES_ACTION, 'label' => 'Memfinalkan catatan progres'],
        'progres.correct' => [...self::PROGRES_ACTION, 'label' => 'Membuat koreksi catatan final'],
        'laporan.view' => ['module' => 'Laporan elektrifikasi', 'label' => 'Melihat laporan dan draf milik sendiri', 'requires' => []],
        'laporan.create' => [...self::LAPORAN_ACTION, 'label' => 'Membuat draf laporan'],
        'laporan.update' => [...self::LAPORAN_ACTION, 'label' => 'Mengubah draf laporan milik sendiri'],
        'laporan.delete' => [...self::LAPORAN_ACTION, 'label' => 'Menghapus draf laporan milik sendiri'],
        'antrean.view' => ['module' => 'Antrean pemeriksaan', 'label' => 'Melihat antrean dan detail pengajuan', 'requires' => []],
        'antrean.assign' => [...self::ANTREAN_ACTION, 'label' => 'Menugaskan petugas pemeriksaan'],
        self::FOLLOW_UP => ['module' => 'Tindak lanjut', 'label' => 'Menindaklanjuti pengajuan yang ditugaskan', 'requires' => []],
        'verifikasi.view' => ['module' => 'Hasil verifikasi', 'label' => 'Melihat pekerjaan verifikasi yang ditugaskan', 'requires' => []],
        'verifikasi.manage' => [...self::VERIFIKASI_ACTION, 'label' => 'Menyimpan dan memfinalkan hasil verifikasi'],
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
