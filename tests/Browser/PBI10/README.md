# Pengujian GUI PBI-10 — Riwayat Pengajuan

Sembilan TC aktif menggunakan Laravel Dusk dan Chrome. Setiap skenario berada dalam satu file PHP di namespace `Tests\Browser\PBI10`. `PBI10Test.php` merupakan template contoh yang tetap dilewati dengan alasan eksplisit.

## Menjalankan pengujian

Jalankan dari root proyek dengan PHP 8.3 yang memiliki `pdo_sqlite`, dependensi Composer, Chrome dan ChromeDriver yang kompatibel. Aset `public/build/manifest.json` harus tersedia dari `npm run build`. Hentikan Vite sebelum menjalankan tes GUI.

```powershell
php artisan dusk --filter="PBI10"
php artisan dusk --filter="TC1001_TampilkanRiwayatPengajuanTest"
```

Untuk memilih TC lain, gunakan nama class pada tabel. Di Windows, opsi `--without-tty` dapat digunakan sebelum `--filter`.

| TC | Class | Skenario |
| --- | --- | --- |
| TC1001 | `TC1001_TampilkanRiwayatPengajuanTest` | Riwayat pengajuan terkirim |
| TC1002 | `TC1002_RiwayatHanyaMilikPenggunaLoginTest` | Pembatasan riwayat milik pengguna |
| TC1003 | `TC1003_SembunyikanPengajuanDraftTest` | Draf dikecualikan dari riwayat |
| TC1004 | `TC1004_TampilkanTanggalCatatanAwalTest` | Tanggal pengiriman dari catatan awal |
| TC1005 | `TC1005_FallbackTanggalTidakTersediaTest` | Penanganan tanggal kosong |
| TC1006 | `TC1006_TampilkanDesaDanKabupatenTest` | Nama desa dan kabupaten/kota |
| TC1007 | `TC1007_FallbackAlamatLokasiTest` | Penanganan alamat alternatif |
| TC1008 | `TC1008_PencarianRiwayatPengajuanTest` | Pencarian dalam riwayat milik pengguna |
| TC1009 | `TC1009_FilterStatusDanPeriodeTest` | Filter status dan periode |

## Demo dan isolasi

Chrome tampil secara default. `PBI10_DEMO_PAUSE` mengatur jeda dalam milidetik, dengan nilai bawaan 3000. Untuk verifikasi otomatis tanpa jeda:

```powershell
$env:PPL_DUSK_HEADLESS = '1'
$env:PBI10_DEMO_PAUSE = '0'
php artisan dusk --without-tty --filter="PBI10"
Remove-Item Env:PPL_DUSK_HEADLESS,Env:PBI10_DEMO_PAUSE
```

`HistoryEnvironment.php` dan `PBI10DuskSupport.php` menyiapkan server lokal, ChromeDriver, fixture riwayat, SQLite sementara di `storage/framework/testing/`, serta penyimpanan khusus tes. Bootstrap `tests/Support/IsolatedDuskApplication.php` dipakai oleh PHPUnit, server lokal, dan template agar pemuatan environment kelas sebelumnya tidak mengubah koneksi uji. Skema disiapkan setelah driver, nama database, dan daftar koneksi diperiksa. Data TiDB dan R2 terisolasi dari fixture.

Jika driver atau port gagal, periksa versi ChromeDriver dan PHP. Jika halaman gagal dimuat, periksa manifest Vite serta artefak Dusk di `tests/Browser/screenshots/`, `console/`, dan `source/`. Artisan Dusk membersihkan artefak sebelumnya pada awal eksekusi. Dusk juga dapat menukar `.env` sementara bila tersedia `.env.dusk`; gunakan salinan proyek terisolasi jika perlu mempertahankan artefak dan konfigurasi lokal.

Panduan gabungan empat PBI tersedia di [README PBI-19](../PBI19/README.md).

## Status verifikasi

Pada 21 Desember 2026, filter `PBI10` melalui Artisan Dusk meluluskan 9 metode dengan 81 assertion. Satu metode template `PBI10Test.php` dilewati sesuai definisi sebelumnya. Filter individual TC1001 dan TC1009 juga lulus. Verifikasi berjalan di Chrome headless pada salinan proyek terisolasi.
