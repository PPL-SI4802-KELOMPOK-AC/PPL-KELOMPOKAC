# GUI PBI-23, satu test case per file

Chrome ditampilkan dan setiap TC menyiapkan SQLite sementara sendiri. Data TiDB tidak diubah.
Jalankan salah satu perintah di bawah untuk menjalankan satu TC saja:

```powershell
php artisan dusk --filter=TC2301Test
php artisan dusk --filter=TC2302Test
php artisan dusk --filter=TC2303Test
php artisan dusk --filter=TC2304Test
php artisan dusk --filter=TC2305Test
php artisan dusk --filter=TC2306Test
php artisan dusk --filter=TC2307Test
php artisan dusk --filter=TC2308Test
php artisan dusk --filter=TC2309Test
php artisan dusk --filter=TC2310Test
php artisan dusk --filter=TC2311Test
php artisan dusk --filter=TC2312Test
php artisan dusk --filter=TC2313Test
php artisan dusk --filter=TC2314Test
php artisan dusk --filter=TC2315Test
php artisan dusk --filter=TC2316Test
php artisan dusk --filter=TC2317Test
```

Jeda bawaan: 3 detik setelah tindakan, pengetikan 80 ms per karakter, dan 5 detik pada hasil akhir.
Untuk memberi waktu penjelasan lebih panjang, gunakan terminal yang sama:

```powershell
$env:DUSK_STEP_PAUSE="5000"
$env:DUSK_TYPING_PAUSE="120"
$env:DUSK_RESULT_PAUSE="10000"
php artisan dusk --filter=TC2301Test
```

Hapus override untuk kembali ke jeda bawaan:

```powershell
Remove-Item Env:DUSK_STEP_PAUSE,Env:DUSK_TYPING_PAUSE,Env:DUSK_RESULT_PAUSE -ErrorAction SilentlyContinue
```

Hanya jika memang ingin menjalankan seluruh TC: `php artisan dusk tests/Browser/PBI23`.
Kode persiapan dan helper bersama berada di `PBI23TestCase.php` (kelas abstrak yang tidak dijalankan sebagai tes tersendiri).
Screenshot hasil ada di `tests/Browser/screenshots`.

## Skenario yang tersedia

| TC | Skenario |
| --- | --- |
| TC-23-01 | Buka Pengguna & peran, ringkasan, daftar dan kontrol pengelolaan |
| TC-23-02 | Tambah akun valid, hash password, dan audit |
| TC-23-03 | Cari nama/email, filter gabungan, reset, dan ringkasan global |
| TC-23-04 | Edit identitas, peran dan password; password lama ditolak; akses peran baru |
| TC-23-05 | Edit tanpa mengganti password dan login dengan password lama |
| TC-23-06 | Nonaktifkan akun dengan riwayat, sesi lama ditolak, login ulang ditolak |
| TC-23-07 | Aktifkan kembali akun dan login sesuai peran |
| TC-23-08 | Hapus akun yang memenuhi syarat dan pertahankan audit lama |
| TC-23-09 | Tolak penghapusan tanpa persetujuan dan batalkan konfirmasi |
| TC-23-10 | Email duplikat/salah/kosong, nama kosong, password terlalu pendek/panjang, konfirmasi berbeda |
| TC-23-11 | Tolak hapus akun yang punya relasi dan pastikan penonaktifan tetap tersedia |
| TC-23-12 | Tolak hapus, nonaktifkan, dan turunkan peran akun Admin sendiri |
| TC-23-13 | Dua sesi mengajukan tindakan terhadap satu sama lain, minimal satu Admin tetap aktif |
| TC-23-14 | Tolak hapus jika referensi muncul setelah halaman konfirmasi dibuka |
| TC-23-15 | Tolak hapus ketika pemeriksaan referensi tidak dapat dilakukan |
| TC-23-16 | Tolak non-Admin pada daftar, konfirmasi, tambah, ubah, nonaktifkan, dan hapus |
| TC-23-17 | Audit gagal membatalkan tambah, ubah, dan hapus, lalu operasi berhasil setelah pulih |

ID dan alur mengikuti tabel TC-23-01–17 dari deskripsi terbaru yang diberikan pengguna.
Bagian User Story, KP-19, dan Catatan dalam lampiran masih membahas dashboard PBI-19;
bagian tersebut tidak dijadikan dasar tes pengelolaan akun PBI-23.

TC-23-13 mengirim permintaan dari dua sesi browser sebelum mengambil hasil keduanya.
TC-23-14 memeriksa referensi baru saat konfirmasi dikirim. Tes feature tambahan memakai
dua koneksi SQLite WAL untuk menyimpan referensi ketika transaksi hapus masih berjalan.
Tes ini berjalan di SQLite. Perilaku transaksi di TiDB belum diuji langsung.
TC-23-17 memakai trigger SQLite pada database sementara untuk menguji pembatalan transaksi saat audit gagal.

Tes dashboard dikelola dalam suite **PBI-19 Demo** di `tests/Browser/PBI19/phpunit.demo.xml`.

## Mengaktifkan hapus akun di aplikasi

Terapkan migrasi `2026_12_12_000001_add_deletion_eligible_to_users.php` pada database aplikasi
setelah migrasi PBI-24. Migrasi menambahkan status yang awalnya kosong untuk akun lama.
Akun baru yang dibuat lewat panel Admin setelah migrasi dapat diperiksa untuk dihapus.
Login pertama menandai akun sebagai sudah digunakan. Akun sendiri, akun yang pernah
digunakan, akun berelasi, dan akun yang kelayakannya belum pasti ditolak untuk dihapus.
Untuk akun yang dihapus, log admin menyimpan nama dan ID akun secara terpisah.

Pada 12 Desember 2026 seluruh 17 skenario PBI-23 terverifikasi lulus di Chrome.
TC-23-13 lulus pada pengujian ulang setelah perbaikan pengalihan halaman dan
pemisahan sesi uji. Seluruh 17 skenario GUI PBI-24 juga lulus.
