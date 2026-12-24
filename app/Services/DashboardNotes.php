<?php

namespace App\Services;

final class DashboardNotes
{
    public static function notes(array $regions, array $submissions, bool $scoped): array
    {
        $unknownTarget = $regions['unknownTarget'];
        $excluded = $regions['excluded'];
        $undated = $submissions['undated'];
        $unlinked = $submissions['unlinked'];
        $notes = [
            'KK terlayani belum tersedia: realisasi pelayanan KK belum dicatat secara terstruktur.',
            'PLTS selesai menghitung pengajuan dengan status terkini Selesai. Jumlah unit dan wilayah PLTS terpasang masih memerlukan data pemasangan.',
            'Antrean pemeriksaan menggunakan status Diajukan. Status grafik adalah status terkini, bukan snapshot historis.',
        ];
        if ($unknownTarget) {
            $notes[] = "$unknownTarget wilayah belum memiliki angka KK sasaran. Jumlah sasaran lengkap belum tersedia.";
        }
        if ($undated) {
            $notes[] = "$undated pengajuan tidak memiliki riwayat pengiriman awal dan tidak disertakan pada filter tahun.";
        }
        if ($unlinked) {
            $notes[] = "$unlinked pengajuan belum terhubung ke master wilayah. Lokasi pengajuan tersebut belum dapat dihitung sebagai wilayah terpetakan.";
        }
        if ($scoped) {
            $notes[] = 'Saat filter wilayah atau kondisi listrik aktif, pengajuan dihitung jika terhubung ke master wilayah yang sesuai.';
        } elseif ($excluded) {
            $notes[] = "$excluded wilayah di luar atau belum teridentifikasi sebagai Jawa Barat dikecualikan.";
        }

        return $notes;
    }

    public static function periodDescription(?int $year, bool $scoped): string
    {
        $description = $year
            ? 'Pengajuan dikirim dan wilayah dengan pengajuan/progres pada tahun terpilih. Status serta KK sasaran memakai data terkini.'
            : 'Seluruh pengajuan terkirim dan master wilayah Jawa Barat. Status serta KK sasaran memakai data terkini.';
        if ($scoped) {
            $description = $year
                ? 'Pengajuan yang dikirim pada tahun terpilih dan wilayah dengan pengajuan/progres pada tahun tersebut, sesuai filter aktif.'
                : 'Pengajuan terkirim dan master wilayah Jawa Barat sesuai filter aktif.';
        }

        return $description;
    }
}
