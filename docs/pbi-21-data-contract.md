# PBI-21: kontrak data progres elektrifikasi

PBI-21 memakai `wilayah.id`, `pengajuan_plts.id`, dan `users.id` yang sudah ada.
Data progres disimpan di `progres_elektrifikasi`. Pemeriksaan TiDB menunjukkan tabel
sudah ada dengan kolom `id`, `wilayah_id`, `pengajuan_id`, `dicatat_oleh`,
`tahap_progres`, `catatan_progres`, dan `tanggal_progres`; tabel tersebut saat
diperiksa masih kosong. Kode aplikasi memakai `tahap_progres` dan `catatan_progres`
yang sudah ada dan tidak mengaktifkan timestamp Eloquent otomatis.

Proyek menggunakan TiDB bersama. DDL di bawah hanya usulan perubahan aditif untuk
ditinjau pemilik database; file ini tidak menjalankan DDL. Jangan jalankan `migrate`
pada database bersama.

## Kolom yang dibaca aplikasi

| Kolom | Makna |
|---|---|
| `id` | ID catatan progres |
| `wilayah_id` | Wilayah yang ditangani |
| `pengajuan_id` | Pengajuan opsional dari wilayah yang sama |
| `tahap_progres` | `Survei`, `Pemasangan`, atau `Selesai`; draf boleh kosong |
| `tanggal_progres` | Tanggal kejadian; draf boleh kosong |
| `capaian_kk` | Jumlah KK yang sudah terlayani secara kumulatif; draf boleh kosong |
| `catatan_progres` | Catatan perkembangan |
| `status` | `draft` atau `final` |
| `dicatat_oleh` | Petugas Pemerintah pemilik draf/pencatat |
| `finalized_by`, `finalized_at` | Petugas dan waktu finalisasi |
| `dikoreksi_dari_id` | Catatan final yang dikoreksi, bila ada |
| `alasan_koreksi` | Alasan koreksi; wajib saat finalisasi koreksi |
| `created_at`, `updated_at` | Tidak tersedia pada tabel saat ini dan tidak dipakai model |

## Perubahan skema yang diperlukan

Kolom tahap dan tanggal perlu nullable agar draf yang belum lengkap bisa disimpan.
Tambahkan status draf/final, capaian kumulatif, metadata finalisasi, serta relasi
koreksi. Hitungan saat pemeriksaan adalah nol, sehingga nilai awal `draft` tidak
mengubah catatan lama. SQL satu kali yang tercatat di repo ada pada
[`database/sql/2026_12_01_add_pbi21_progress_fields.sql`](../database/sql/2026_12_01_add_pbi21_progress_fields.sql).
Sebelum dijalankan, cocokkan lagi kolom/index aktual dan pastikan perubahan belum
diterapkan oleh anggota tim lain. Kolom foreign key wilayah, pengajuan, dan pencatat
yang sudah ada tetap dipakai. Setelah disetujui dan diterapkan, periksa ulang dengan
`SHOW CREATE TABLE progres_elektrifikasi`.

## Makna angka dan laporan

`wilayah.jumlah_kk_terdampak` bermakna KK belum berlistrik pada aplikasi saat ini.
PBI-21 tidak menggunakannya sebagai target atau capaian terlayani. `capaian_kk`
adalah nilai kumulatif terpisah pada setiap catatan progres final. Tahap pekerjaan
tidak otomatis menyatakan semua KK di wilayah sudah terlayani.

Untuk PBI-22, gunakan `LaporanProgresElektrifikasi::terbaruPerWilayahSampai($akhir)`.
Method itu membuang draf, mengganti catatan yang dirujuk oleh koreksi final, lalu
memilih catatan final terbaru per wilayah sampai tanggal akhir periode. Catatan
final lama tetap tersimpan sebagai jejak koreksi.
