# PBI-01 · Kelola data wilayah (KF-17)

Dari direktori utama proyek, pilih satu perintah untuk menjalankan satu skenario di Chrome.
Nama kelas mengikuti nomor PBI, sedangkan ID skenario mengikuti KF-17.
Filter `TC1701Test` dan seterusnya sudah digunakan oleh PBI-17.

| ID | Skenario | Perintah |
| --- | --- | --- |
| TC-17-01 | Tambah wilayah dan periksa petugas pembuat (`created_by`) | `php artisan dusk --filter=TC0101Test` |
| TC-17-02 | Ubah KK Mekarjaya dan periksa riwayat pengajuan | `php artisan dusk --filter=TC0102Test` |
| TC-17-03 | Setujui penghapusan desa tanpa relasi | `php artisan dusk --filter=TC0103Test` |
| TC-17-04 | Kosongkan nama dan alamat lengkap yang memuat kecamatan | `php artisan dusk --filter=TC0104Test` |
| TC-17-05 | Masukkan lintang 91 dan bujur 181 | `php artisan dusk --filter=TC0105Test` |
| TC-17-06 | Batalkan penghapusan dan pastikan data tetap ada | `php artisan dusk --filter=TC0106Test` |
| TC-17-07 | Buka URL pengelolaan sebagai Masyarakat dan periksa HTTP 403 | `php artisan dusk --filter=TC0107Test` |

Untuk menjalankan ketujuh skenario sekaligus, gunakan `php artisan dusk tests/Browser/PBI01`.
Perintah ini menggantikan filter lama `PBI01Test`.

## Persiapan dan jeda demo

Gunakan aset hasil `npm.cmd run build` dengan server Vite berhenti.
`PBI01TestCase.php` menyiapkan server lokal, Chrome, dan SQLite sementara untuk setiap skenario.
Setiap tes dapat dijalankan tanpa tes sebelumnya. Hasil tangkapan layar tersimpan di
`tests/Browser/screenshots/PBI01/` dengan nama yang mengikuti ID skenario.

Jeda bawaan mengikuti Sprint 2. Setiap langkah diberi jeda 3 detik, pengetikan 80 milidetik
per karakter, dan hasil akhir 5 detik. Untuk mengatur jeda di PowerShell, gunakan milidetik.
Contoh untuk demo yang lebih lambat

```powershell
$env:DUSK_STEP_PAUSE = '5000'
$env:DUSK_TYPING_PAUSE = '120'
$env:DUSK_RESULT_PAUSE = '10000'
php artisan dusk --filter=TC0102Test
```

Buka terminal baru untuk kembali ke pengaturan bawaan.
