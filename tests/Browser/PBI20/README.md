# Pengujian GUI PBI-20 — Kandidat Prioritas Wilayah

PBI-20 memiliki 8 TC utama. Setiap TC berada di satu file PHP dan berjalan dengan
Laravel Dusk di Chrome. Skenario menguji halaman `/pemerintah/kandidat-prioritas/kelola` dengan fixture lokal.

## Menjalankan satu TC

Jalankan perintah dari root proyek dengan PHP, dependensi Composer, Chrome, dan ChromeDriver
yang kompatibel. Aset Vite harus sudah dibangun dan `public/build/manifest.json` harus tersedia.
Pilih satu baris untuk menjalankan satu skenario. Nama kelas berada dalam namespace `Tests\Browser\PBI20` dan sama dengan nama file tanpa `.php`.

```powershell
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_01_MelihatDaftarKandidatTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_02_MencariWilayahTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_03_MenambahkanKandidatWilayahTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_05_MengelolaCatatanPertimbanganTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_06_MengubahUrutanPrioritasTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_07_MengeluarkanKandidatTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/TC_PBI20_08_MemvalidasiHakAksesDanMasterWilayahTest.php
```

## Menjalankan seluruh TC PBI-20

```powershell
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-20 Demo'
```

Suite GUI hanya menemukan file `TC_PBI20_*Test.php`. Untuk menjalankan pemeriksaan backend dan migration secara terpisah:

```powershell
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI20/KandidatPrioritasBackendTest.php tests/Browser/PBI20/KandidatPrioritasMigrationTest.php
```

## Jeda demonstrasi GUI

Mode demo aktif secara bawaan untuk PBI-19 dan PBI-20, termasuk saat menjalankan satu TC dengan `phpunit.dusk.xml`. Chrome terlihat secara bawaan. [GuiDemoBrowser.php](../../Support/GuiDemoBrowser.php) menunggu dokumen siap setelah navigasi. Setiap TC tetap memakai `waitFor` dan `waitUntil` untuk menunggu kondisi aplikasi.

| Interaksi | Jeda default | Variabel lingkungan |
| --- | ---: | --- |
| Klik, pilihan dropdown, hover, ubah ukuran jendela, dan setelah mengisi kolom | 1800 ms | `PBI_GUI_DEMO_STEP_MS` |
| Mengetik | 160 ms per karakter | `PBI_GUI_DEMO_TYPING_MS` |
| Buka, muat ulang, kembali, atau maju | 2400 ms | `PBI_GUI_DEMO_PAGE_MS` |
| Aksi simpan, ubah, hapus, atau perubahan status | 3000 ms | `PBI_GUI_DEMO_CHANGE_MS` |
| Tampilan akhir tiap TC | 5000 ms | `PBI_GUI_DEMO_RESULT_MS` |

Jalankan satu TC, seluruh TC PBI-20, atau gabungan kedua PBI dari root proyek.

```powershell
$env:PBI_GUI_DEMO = "1"
$env:PBI19_HEADLESS = "0"
$env:PBI20_HEADLESS = "0"
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml tests/Browser/PBI20/TC_PBI20_01_MelihatDaftarKandidatTest.php
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-20 Demo'
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml
```

Untuk mengubah durasi, atur variabel yang sesuai sebelum menjalankan tes. Contoh berikut mengubah jeda tindakan menjadi 2000 ms dan kemudian mengembalikannya ke nilai default. Nilai 0 menonaktifkan jeda untuk tahap yang dipilih.

```powershell
$env:PBI_GUI_DEMO_STEP_MS = "2000"
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-20 Demo'
Remove-Item Env:PBI_GUI_DEMO_STEP_MS
```

Untuk menjalankan tes tanpa jeda demo, set `$env:PBI_GUI_DEMO = "0"` sebelum menjalankan perintah PHPUnit. Aktifkan kembali demo dengan `$env:PBI_GUI_DEMO = "1"` atau `Remove-Item Env:PBI_GUI_DEMO`. Atur `PBI20_HEADLESS=1` hanya jika Chrome tidak perlu terlihat.

Jika ChromeDriver khusus diperlukan, atur `PBI20_CHROMEDRIVER` ke path executable yang kompatibel sebelum menjalankan tes.

## Support, data uji, dan keamanan

Trait `PBI20DuskSupport` di [PBI20DuskSupport.php](PBI20DuskSupport.php) menyiapkan server Laravel lokal, ChromeDriver, akun uji, wilayah, pengajuan, kandidat, dan riwayat sesuai kebutuhan tiap TC. TC-PBI20-03 memakai dua sesi browser.

Suite GUI memakai file SQLite sementara `pbi20-dusk-<token>.sqlite` di direktori temp sistem PHP. Koneksi uji dan foreign key diperiksa sebelum skema fixture disiapkan. File SQLite dibersihkan setelah sesi uji. **TiDB tidak diakses atau diubah.** Tidak perlu mengubah `.env` atau menjalankan migration pada database proyek.

## Screenshot dan hasil browser

TC aktif tidak memanggil screenshot pada langkah yang berhasil. Karena itu, hasil lulus dilihat di terminal dan tidak otomatis menghasilkan screenshot.

- Dusk menyimpan screenshot kegagalan, log konsol, dan sumber halaman yang direkam ke direktori temp sistem PHP `pbi20-dusk-<token>.sqlite-artifacts/`. Lokasinya dapat ditemukan dari direktori yang dikembalikan oleh `php -r "echo sys_get_temp_dir();"`.
- Folder artefak dapat tetap tersedia setelah file SQLite dihapus untuk membantu diagnosis.

## Skenario yang tersedia

| TC | Skenario | File pengujian | Cakupan | Status terakhir |
| --- | --- | --- | --- | --- |
| TC-PBI20-01 | Melihat Daftar Kandidat | [TC_PBI20_01_MelihatDaftarKandidatTest.php](TC_PBI20_01_MelihatDaftarKandidatTest.php) | Buka halaman sebagai Pemerintah, lalu periksa kandidat yang ditampilkan, ringkasan jumlah, dan prioritas pertama. | Lulus |
| TC-PBI20-02 | Mencari Wilayah | [TC_PBI20_02_MencariWilayahTest.php](TC_PBI20_02_MencariWilayahTest.php) | Cari wilayah di dialog tambah berdasarkan nama wilayah, kecamatan, atau kabupaten/kota. Periksa identitas hasil, penanda kandidat, pilihan beberapa wilayah lintas halaman, autocomplete tabel, serta filter kabupaten dan kondisi listrik. | Lulus |
| TC-PBI20-03 | Menambahkan Kandidat Wilayah | [TC_PBI20_03_MenambahkanKandidatWilayahTest.php](TC_PBI20_03_MenambahkanKandidatWilayahTest.php) | Tambahkan wilayah dari satu sesi. Coba simpan pilihan yang sama dari sesi lain yang sudah membuka dialog. Periksa pesan duplikat serta hanya satu kandidat dan satu riwayat tercatat. | Lulus |
| TC-PBI20-04 | Melihat Detail dan Indikator Kandidat | [TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest.php](TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest.php) | Periksa identitas, koordinat, jumlah KK dan pengajuan per status, serta akses foto dan pagination galeri. Keterangan acuan 2024 diperiksa di bawah tabel. | Lulus |
| TC-PBI20-05 | Mengelola Catatan Pertimbangan | [TC_PBI20_05_MengelolaCatatanPertimbanganTest.php](TC_PBI20_05_MengelolaCatatanPertimbanganTest.php) | Tambahkan catatan, edit, lalu buka ulang detail. Periksa catatan terbaru tersimpan dan riwayat mencatat petugas. | Lulus |
| TC-PBI20-06 | Mengubah Urutan Prioritas | [TC_PBI20_06_MengubahUrutanPrioritasTest.php](TC_PBI20_06_MengubahUrutanPrioritasTest.php) | Gunakan Naik dan Turun, serta periksa batas posisi. Buka kembali daftar sebagai petugas lain dan periksa urutan 1–3 tetap tersimpan. | Lulus |
| TC-PBI20-07 | Mengeluarkan Kandidat | [TC_PBI20_07_MengeluarkanKandidatTest.php](TC_PBI20_07_MengeluarkanKandidatTest.php) | Batalkan pengeluaran, lalu konfirmasi. Periksa posisi kandidat tersisa dirapatkan, riwayat tercatat, serta wilayah master dan pengajuan tetap ada. | Lulus |
| TC-PBI20-08 | Memvalidasi Hak Akses dan Master Wilayah | [TC_PBI20_08_MemvalidasiHakAksesDanMasterWilayahTest.php](TC_PBI20_08_MemvalidasiHakAksesDanMasterWilayahTest.php) | Periksa pembatasan untuk tamu, akun masyarakat, dan Pemerintah nonaktif. Pastikan Pemerintah aktif masih bisa membuka detail dan menyunting catatan kandidat yang kehilangan master. | Lulus |

## Status verifikasi

Regresi integrasi Verifikasi dan Tindak Lanjut pada 12 Desember 2026 meluluskan **15 metode GUI pada 8 ID TC** dengan **531 assertion**. TC-PBI20-02 memiliki metode terpisah untuk pencarian penambahan dan filter daftar.

Dengan jeda bawaan dan Chrome terlihat, **8 dari 8 TC PBI-20 lulus** dengan **112 assertion**. Eksekusi gabungan dengan enam TC utama dan 20 tes regresi PBI-19 meluluskan 34 tes dalam sekitar 12 menit 37 detik. Jumlah assertion dapat berubah karena Dusk mengulang pemeriksaan teks saat menunggu hasil.

Pada verifikasi terpisah, tes backend dan migration PBI-20 melaporkan **11 tes dan 121 assertion** di SQLite `:memory:`.

## Keterbatasan

- Untuk data kosong, detail menampilkan **Belum tersedia**. Keterangan sumber KK ada di bawah tabel daftar.
- Tes perubahan status menjalankan route Verifikasi dan Tindak Lanjut di SQLite dengan layanan `FinalVerification` yang digunakan aplikasi. Tes memeriksa rekap status pada Dashboard Pemerintah dan detail kandidat setelah dibuka ulang.
- Dua sesi pada TC-PBI20-03 memverifikasi penolakan pilihan yang sudah kedaluwarsa. Suite ini tidak menguji transaksi tulis yang berjalan bersamaan di TiDB.
