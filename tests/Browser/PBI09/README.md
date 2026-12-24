# Pengujian GUI PBI-09 — Pengiriman Pengajuan

Sembilan TC aktif menggunakan Laravel Dusk dan Chrome. Setiap skenario berada dalam satu file PHP di namespace `Tests\Browser\PBI09`.

## Menjalankan pengujian

Jalankan dari root proyek dengan PHP 8.3 yang memiliki `pdo_sqlite`, dependensi Composer, Chrome dan ChromeDriver yang kompatibel. Aset `public/build/manifest.json` harus tersedia dari `npm run build`. Hentikan Vite sebelum menjalankan tes GUI.

```powershell
php artisan dusk --filter="PBI09"
php artisan dusk --filter="TC0901_KirimPengajuanDenganDataValidTest"
```

Untuk memilih TC lain, gunakan nama class pada tabel. Di Windows, opsi `--without-tty` dapat digunakan sebelum `--filter`.

| TC | Class | Skenario |
| --- | --- | --- |
| TC0901 | `TC0901_KirimPengajuanDenganDataValidTest` | Pengiriman pengajuan valid |
| TC0902 | `TC0902_TolakDataUtamaKosongTest` | Validasi data utama kosong |
| TC0903 | `TC0903_TolakLokasiTidakValidTest` | Validasi lokasi |
| TC0904 | `TC0904_TolakPengajuanTanpaFotoBuktiTest` | Validasi bukti foto wajib |
| TC0905 | `TC0905_TolakFotoDenganFormatAtauUkuranTidakValidTest` | Validasi format dan ukuran foto |
| TC0906 | `TC0906_TolakJumlahFotoMelebihiBatasTest` | Validasi jumlah foto |
| TC0907 | `TC0907_KirimDenganKoordinatOpsionalKosongTest` | Pengiriman tanpa koordinat opsional |
| TC0908 | `TC0908_TolakKoordinatTidakLengkapTest` | Validasi koordinat tidak lengkap |
| TC0909 | `TC0909_PerbaikiDraftDanKirimUlangTest` | Perbaikan draft dan pengiriman ulang |

## Demo dan isolasi

Chrome tampil secara default. `PBI09_DEMO_PAUSE` mengatur jeda dalam milidetik, dengan nilai bawaan 3000. Untuk verifikasi otomatis tanpa jeda:

```powershell
$env:PPL_DUSK_HEADLESS = '1'
$env:PBI09_DEMO_PAUSE = '0'
php artisan dusk --without-tty --filter="PBI09"
Remove-Item Env:PPL_DUSK_HEADLESS,Env:PBI09_DEMO_PAUSE
```

`DraftEnvironment.php` dan `PBI09DuskSupport.php` menyiapkan server lokal, ChromeDriver, fixture pengajuan, SQLite sementara di `storage/framework/testing/`, serta penyimpanan lokal khusus tes. Bootstrap bersama `tests/Support/IsolatedDuskApplication.php` hanya mendaftarkan koneksi SQLite milik tes. Skema dibuat setelah pemeriksaan driver, nama database, dan daftar koneksi. Bukti uji menggunakan penyimpanan lokal, terisolasi dari R2 dan TiDB.

Jika driver atau port gagal, periksa versi ChromeDriver dan PHP. Jika halaman gagal dimuat, periksa manifest Vite, log di penyimpanan uji, serta artefak Dusk di `tests/Browser/screenshots/`, `console/`, dan `source/`. Artisan Dusk membersihkan artefak sebelumnya pada awal eksekusi. Dusk juga dapat menukar `.env` sementara bila tersedia `.env.dusk`; gunakan salinan proyek terisolasi jika perlu mempertahankan artefak dan konfigurasi lokal.

Panduan gabungan empat PBI tersedia di [README PBI-19](../PBI19/README.md).

## Status verifikasi

Pada 21 Desember 2026, filter `PBI09` melalui Artisan Dusk meluluskan 9 metode dengan 58 assertion. Filter individual TC0901 dan TC0904 juga lulus. Verifikasi berjalan di Chrome headless pada salinan proyek terisolasi.
