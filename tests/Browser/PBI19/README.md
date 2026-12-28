# Pengujian GUI PBI-19 — Dashboard Pemerintah

PBI-19 memiliki 6 TC utama. Setiap TC berada di satu file PHP dan berjalan dengan
Laravel Dusk di Chrome. Skenario menguji halaman `/pemerintah/dashboard` dengan fixture lokal.

## Menjalankan satu TC

Jalankan perintah dari root proyek dengan PHP, dependensi Composer, Chrome, dan ChromeDriver
yang kompatibel. Aset Vite harus sudah dibangun dan `public/build/manifest.json` harus tersedia.
Pilih satu baris untuk menjalankan satu skenario. Nama kelas berada dalam namespace `Tests\Browser\PBI19` dan sama dengan nama file tanpa `.php`.

```powershell
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_04_MengubahKonfigurasiDashboardTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_06_MemvalidasiKepemilikanDanIndikatorTest.php
```

## Menjalankan seluruh TC PBI-19

```powershell
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-19 Demo'
```

## Menjalankan regresi dashboard

Jalankan [PBI19DashboardRegressionTest.php](PBI19DashboardRegressionTest.php) secara terpisah dari enam TC demo. Regresi mencakup login, validasi filter, data terbaru, peta interaktif, pemulihan setelah galat, serta tampilan seluler.

```powershell
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/PBI19DashboardRegressionTest.php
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

Jalankan satu TC, seluruh TC PBI-19, atau gabungan kedua PBI dari root proyek.

```powershell
$env:PBI_GUI_DEMO = "1"
$env:PBI19_HEADLESS = "0"
$env:PBI20_HEADLESS = "0"
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml tests/Browser/PBI19/TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-19 Demo'
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml
```

Untuk mengubah durasi, atur variabel yang sesuai sebelum menjalankan tes. Contoh berikut mengubah jeda tindakan menjadi 2000 ms dan kemudian mengembalikannya ke nilai default. Nilai 0 menonaktifkan jeda untuk tahap yang dipilih.

```powershell
$env:PBI_GUI_DEMO_STEP_MS = "2000"
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-19 Demo'
Remove-Item Env:PBI_GUI_DEMO_STEP_MS
```

Untuk menjalankan tes tanpa jeda demo, set `$env:PBI_GUI_DEMO = "0"` sebelum menjalankan perintah PHPUnit. Aktifkan kembali demo dengan `$env:PBI_GUI_DEMO = "1"` atau `Remove-Item Env:PBI_GUI_DEMO`. Atur `PBI19_HEADLESS=1` hanya jika Chrome tidak perlu terlihat.

## Support, data uji, dan keamanan

Trait `PBI19TestCase` di [PBI19TestCase.php](PBI19TestCase.php) menyiapkan server Laravel lokal, ChromeDriver, dan fixture melalui `Tests\Support\StaffAccessFixture`. Fixture mencakup akun Pemerintah, wilayah, pengajuan PLTS beserta riwayat, dan konfigurasi dashboard tersimpan sesuai kebutuhan tiap TC.

Suite memakai file SQLite sementara `storage/framework/testing/pbi19-dusk-<token>.sqlite`. Skema dan fixture dibuat di SQLite tersebut setelah koneksi uji diperiksa. File database sementara dibersihkan setelah sesi uji. **TiDB tidak diakses atau diubah.** Tidak perlu mengubah `.env` atau menjalankan migration pada database proyek.

## Screenshot dan hasil browser

Enam TC demo melaporkan hasil lulus di terminal. Suite regresi juga menyimpan screenshot pada langkah tertentu di `tests/Browser/screenshots/PBI19-*.png`. Atur `DUSK_STEP_PAUSE` untuk jeda sebelum pengambilan screenshot regresi, dengan nilai default 2000 ms.

- Dusk menyimpan screenshot kegagalan di `tests/Browser/screenshots/failure-*.png`. Ini mengikuti pengaturan bawaan Dusk yang digunakan kelas dasar tes. Screenshot PBI-19 yang sudah ada di folder tersebut dapat berasal dari suite lama.
- Log konsol berada di `tests/Browser/console/`, dan sumber halaman di `tests/Browser/source/` jika Dusk merekamnya. Log ChromeDriver lokal berada di `storage/framework/testing/pbi19-chrome.log`.

## Skenario yang tersedia

| TC | Skenario | File pengujian | Cakupan | Status terakhir |
| --- | --- | --- | --- | --- |
| TC-PBI19-01 | Melihat Dashboard dan Menggunakan Filter | [TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php](TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php) | Buka dashboard sebagai Pemerintah, terapkan filter kabupaten, kecamatan, desa, tahun, serta kondisi listrik, lalu reset. Periksa jumlah pengajuan berubah dari 3 ke 2 dan kembali ke 3. | Lulus |
| TC-PBI19-02 | Menyimpan Konfigurasi Dashboard | [TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php](TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php) | Simpan filter yang sudah diterapkan walaupun draf filter telah berubah. Periksa konfigurasi milik petugas tersimpan dan nama duplikat ditolak. | Lulus |
| TC-PBI19-03 | Melihat dan Membuka Konfigurasi Tersimpan | [TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php](TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php) | Buka daftar tampilan tersimpan, pilih konfigurasi tahun 2026, lalu periksa filter, periode, dan jumlah pengajuan yang dimuat. | Lulus |
| TC-PBI19-04 | Mengubah Konfigurasi Dashboard | [TC_PBI19_04_MengubahKonfigurasiDashboardTest.php](TC_PBI19_04_MengubahKonfigurasiDashboardTest.php) | Buka formulir edit, periksa nilai awal, lalu ubah nama, tahun, dan cakupan. Periksa daftar yang ditampilkan dan data SQLite. | Lulus |
| TC-PBI19-05 | Menghapus Konfigurasi Dashboard | [TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php](TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php) | Batalkan penghapusan, lalu konfirmasi ulang. Periksa konfigurasi terhapus serta wilayah dan pengajuan tetap ada. | Lulus |
| TC-PBI19-06 | Memvalidasi Kepemilikan dan Indikator | [TC_PBI19_06_MemvalidasiKepemilikanDanIndikatorTest.php](TC_PBI19_06_MemvalidasiKepemilikanDanIndikatorTest.php) | Periksa jumlah pengajuan 0 dan indikator KK terlayani yang bernilai NULL. Sesi petugas lain tidak melihat konfigurasi tersebut dan menerima 404 saat membukanya langsung. | Lulus |

## Status verifikasi

Dengan jeda bawaan dan Chrome terlihat, **6 TC utama dan 20 tes regresi PBI-19 lulus** dengan **472 assertion**. Delapan TC PBI-20 juga lulus dalam eksekusi yang sama, dengan durasi total sekitar 12 menit 37 detik. Jumlah assertion dapat berubah karena Dusk mengulang pemeriksaan teks saat menunggu hasil.

## Keterbatasan

- Peta memakai tile sintetis lokal. Suite tidak memverifikasi layanan peta daring atau nilai indikator produksi.
- Jumlah pengajuan `0` berasal dari filter tanpa pengajuan pada fixture. KK terlayani tetap ditampilkan sebagai **Belum tersedia** saat nilai API `NULL`.
