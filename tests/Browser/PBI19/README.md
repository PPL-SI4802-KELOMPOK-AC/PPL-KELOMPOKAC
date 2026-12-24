# Pengujian GUI PBI-19 — Dashboard Pemerintah

PBI-19 memiliki 5 TC utama. Setiap TC berada di satu file PHP dan berjalan dengan
Laravel Dusk di Chrome. Skenario menguji halaman `/pemerintah/dashboard` dengan fixture SQLite atau CRUD TiDB uji melalui opt-in.

## Menjalankan filter PBI dan TC

Filter bawaan Laravel Dusk dapat memilih seluruh PBI atau satu class TC. Jalankan dari root proyek:

```powershell
php artisan dusk --filter="TC_PBI19_"
php artisan dusk --filter="TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest"
```

Filter `TC_PBI19_` memilih lima file TC utama (enam metode karena TC01 memiliki dua skenario). Filter `PBI19` mencakup TC utama dan `PBI19DashboardRegressionTest`. Untuk memilih satu TC, gunakan nama class sesuai tabel skenario. Filter class menjalankan semua metode pada class tersebut.

## Mengganti data pengujian

Data demo dipusatkan di [PBI19TestData.php](../../Support/PBI19TestData.php). Ubah nilai di file ini sebelum menjalankan ulang TC; tidak perlu mengubah selector atau assertion pada file TC.

### Pemilihan wilayah dinamis

Ubah `MODE`, `YEAR`, dan `MANUAL_REGION` di `tests/Support/PBI19TestData.php`.

| Konfigurasi | Fungsi |
| --- | --- |
| `MODE = 'manual'` | Memakai kode kabupaten, kecamatan dan desa pada `MANUAL_REGION`. |
| `MODE = 'random'` | Memilih satu hierarki valid dari master utama `terangdesa` melalui pembacaan SELECT-only. |
| `YEAR` | Tahun filter; TC04 menguji tahun sebelumnya. |
| `NAMES` | Template nama konfigurasi dengan label wilayah terpilih. |

Cari kode wilayah yang tersedia, lalu siapkan satu pilihan sebelum menjalankan pengujian:

```powershell
php tests/Integration/TiDB/prepare-pbi19-region.php "--find=Kadipaten"
php tests/Integration/TiDB/prepare-pbi19-region.php
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-19 Demo'
```

Perintah persiapan membaca `wilayah` pada `terangdesa` melalui koneksi PDO terpisah yang hanya menjalankan SELECT dan memvalidasi hierarki melalui katalog `public/data/map-boundaries/`. Kondisi NULL diperlakukan sebagai `unknown`. Pilihan disimpan secara lokal di `storage/framework/testing/pbi19-region-selection.json` dan dipakai bersama oleh Dusk SQLite serta integration test TiDB. Jalankan persiapan sekali untuk satu rangkaian; ulangi ketika konfigurasi berubah atau untuk mengacak pilihan berikutnya. Wilayah yang tidak tersedia menghasilkan error tanpa penggantian otomatis.

Fixture SQLite menyalin identitas, koordinat, KK dan kondisi master pilihan pada baris lokal yang sudah tersedia, dan menyesuaikan tahun pengiriman awal. Expected result tetap 3 pengajuan global, 2 pada tahun utama dan 1 pada tahun sebelumnya. Pengajuan tersebut merupakan fixture lokal, bukan jumlah pengajuan aktual TiDB; tidak ada penambahan master pada TiDB. Data regresi yang memiliki fixture tetap tidak ikut berubah. Integration test memakai kode pilihan yang telah divalidasi dan memeriksa hasil POST pada `terangdesa_uji_tim`. Apabila master pilihan belum ada di TiDB uji, konfigurasi tetap dapat disimpan karena validasi wilayah memakai katalog aplikasi. Statistik integration test dihitung dari data aktual TiDB uji; tidak ada master atau pengajuan yang disalin ke TiDB uji.

Riwayat sebelum pengurangan suite: pada 23 Desember 2026, rangkaian demo sebelumnya lulus untuk Banjaran (7 metode, 198 assertion) dan Bogor Sukra (7 metode, 198 assertion). TC02 memperoleh HTTP 201 pada kedua skenario dan seluruh nilai filter, nama normal serta timestamp tersimpan pada SQLite. Enam TC integration test TiDB kemudian berhasil dijalankan dengan skenario Banjaran.

## Verifikasi persisten di TiDB (khusus PBI-19)

Integration test di [PBI19TiDbTest.php](../../Integration/TiDB/PBI19TiDbTest.php) menggunakan data filter dari file konfigurasi yang sama. Suite ini terpisah dari GUI SQLite. Akun fixture `30001` dan profil `30001` telah diverifikasi aktif dan berizin `dashboard.view` di database `terangdesa_uji_tim` pada 23 Desember 2026. Akun kedua khusus regresi kepemilikan API terbentuk setelah persetujuan Admin ID 1: user `387301`, profil `2143351`, tiga audit log ID `30001`, `30002`, `30003`. Kedua akun berizin `dashboard.view`. Tidak perlu melakukan provisioning ulang.

Setelah persetujuan penulisan TiDB diberikan, jalankan lima TC integrasi utama dan, jika diperlukan, regresi kepemilikan API secara terpisah:

```powershell
$env:TIDB_PBI19_ACTOR_ID = '30001'
$env:TIDB_INTEGRATION_WRITE = '1'
try {
    php vendor/bin/phpunit --configuration tests/Integration/TiDB/phpunit.xml --filter PBI19TiDbTest --exclude-group pbi19-ownership --do-not-cache-result
} finally {
    Remove-Item Env:TIDB_INTEGRATION_WRITE
    Remove-Item Env:TIDB_PBI19_ACTOR_ID
}
```

Regresi ownership dapat dijalankan terpisah dengan perintah pada README Integration TiDB.

TC01 membaca halaman, opsi administrasi dan indikator dari API dengan filter. TC02 menyimpan konfigurasi, TC03 membuat fixture sendiri lalu membacanya dari daftar dan detail API. TC04 membuat konfigurasi baru, memperbaruinya melalui API dan memeriksa hasil tersimpan. TC05 membuat konfigurasi baru lalu menghapus hanya ID yang dibuat oleh test tersebut setelah memeriksa pemilik dan penandanya. Regresi kepemilikan API memakai dua akun Pemerintah berizin `dashboard.view`, dan menguji penolakan GET detail, PUT dan DELETE pada konfigurasi unik milik akun pertama. Semua penulisan menggunakan penanda berbeda `AUTO-TC-PBI19-<token>`. ID lama 30001 dan 60001 dilindungi; tidak ada pembaruan atau penghapusan terhadap konfigurasi yang sudah ada sebelum test dimulai.

### Bukti final integration test (23 Desember 2026)

**6 test, 156 assertion lulus** pada TiDB Cloud `terangdesa_uji_tim`. Seluruh 27 metode Browser regression juga lulus dengan **701 assertion** pada SQLite sementara.

| TC | Bukti TiDB dan API | Hasil |
| --- | --- | --- |
| TC01 | Banjaran master 1; `submitted=3`, `mapped=1`, `target_kk=8`, `completed_plts=1` | PASS |
| TC02 | Record 60002; owner 30001, lima filter Banjaran lengkap | PASS |
| TC03 | Record 60003; konfigurasi muncul di daftar dan endpoint detail; dashboard URL berisi lima filter | PASS |
| TC04 | Record 60004; tahun 2026 menjadi 2025, cakupan geografis dan kondisi dikosongkan sesuai expected result, nama berubah menjadi Hasil terkini Banjaran dengan marker yang sama | PASS |
| TC05 | Record 60005 dibuat dan dihapus melalui API dengan HTTP 204; GET kembali 404 dan SELECT independen menghasilkan nol baris | PASS |
| Regresi kepemilikan API | Record 60006; owner 30001, petugas 387301 menerima 404 untuk GET detail, PUT dan DELETE; record tetap berisi filter asli, timestamp tidak berubah | PASS |

Query independen untuk bukti hasil di atas:

```sql
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi,
       created_at, updated_at
FROM terangdesa_uji_tim.government_dashboard_views
WHERE id IN (30001,60001,60002,60003,60004,60005,60006)
ORDER BY id;

SELECT COUNT(*) AS tc05_remaining
FROM terangdesa_uji_tim.government_dashboard_views WHERE id = 60005;

SELECT COUNT(DISTINCT p.id) AS submitted,
       COUNT(DISTINCT CASE WHEN LOWER(TRIM(p.status_terkini))='selesai' THEN p.id END) AS completed
FROM terangdesa_uji_tim.pengajuan_plts p
JOIN terangdesa_uji_tim.wilayah w ON w.id=p.wilayah_id
JOIN (SELECT pengajuan_id, MIN(created_at) AS submitted_at
      FROM terangdesa_uji_tim.riwayat_status_pengajuan
      WHERE jenis_tindakan='pengajuan_baru' AND status_baru='diajukan'
      GROUP BY pengajuan_id) d ON d.pengajuan_id=p.id
WHERE w.kode_referensi='32.10.22.2005' AND w.kondisi_listrik='belum_berlistrik'
  AND p.status_terkini<>'draft' AND d.submitted_at>='2026-01-01' AND d.submitted_at<'2027-01-01';
```

SELECT independen menghasilkan enam baris dengan ID 30001, 60001, 60002, 60003, 60004, 60006. ID 60005 tidak ditemukan. Jumlah pengajuan 3 dan pengajuan selesai 1 cocok dengan API TC01. Record lama 30001 dan 60001 tetap tersedia dengan nilai asli.

### Pembuktian pergantian skenario melalui satu file

Pada 23 Desember 2026, `ACTIVE_SCENARIO` diubah menjadi `bogor_sukra` tanpa mengubah enam file TC. Perintah Dusk dan integration test tidak menetapkan override skenario atau tahun. Hasil **27 test, 701 assertion lulus** pada Browser/SQLite dan **6 test, 156 assertion lulus** pada TiDB, menggunakan dua akun fixture yang sudah ada, ID 30001 dan 387301. Bukti `TC02_SQLITE_EVIDENCE` menunjukkan HTTP 201 dan seluruh filter Bogor Sukra sesuai dengan record TC02 di TiDB.

| TC | Bukti hasil skenario Bogor Sukra |
| --- | --- |
| TC01 | Master 2; 3 pengajuan, 1 wilayah terpetakan, 3 KK sasaran dan 0 pengajuan selesai. |
| TC02 | ID 60007, Dashboard Wilayah Bogor Sukra; lima filter tersimpan. |
| TC03 | ID 60008, Pantauan Bogor Sukra tahun 2026; daftar dan detail dibaca kembali melalui API. |
| TC04 | ID 60009, Hasil terkini Bogor Sukra; tahun berubah menjadi 2025 dan empat filter cakupan dikosongkan sesuai skenario. |
| TC05 | Hanya ID baru 60010 dihapus melalui API; SELECT independen menghasilkan nol baris. |
| Regresi kepemilikan API | ID 60011 milik 30001; petugas 387301 mendapat 404 untuk GET, PUT, dan DELETE; nilai serta timestamp tetap sama. |

SELECT bukti run terbaru:

```sql
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi,
       created_at, updated_at
FROM terangdesa_uji_tim.government_dashboard_views
WHERE id IN (60007, 60008, 60009, 60010, 60011)
ORDER BY id;
```

ID 60007, 60008 dan 60011 tersimpan dengan `2026`, `3212`, `32.12.24`, `32.12.24.2001`, `akses_terbatas`. ID 60009 mempertahankan pemilik dan ID yang sama dengan filter hasil update. ID 60010 tidak ditemukan. Keenam record yang telah ada sebelum pengujian, ID 30001, 60001, 60002, 60003, 60004, 60006, tetap tersedia dan seluruh nilai konfigurasi cocok dengan pemeriksaan preflight.

Bukti di atas berasal dari mekanisme skenario lama. Untuk pilihan saat ini, gunakan MODE dan perintah persiapan wilayah pada bagian Mengganti data pengujian.

Setelah test, gunakan ID dan marker dari output `TIDB_FIXTURE` untuk verifikasi TiDB Cloud:

```sql
SELECT DATABASE() AS database_aktif;
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi,
       created_at, updated_at
FROM terangdesa_uji_tim.government_dashboard_views
WHERE user_id = 30001 AND name LIKE 'AUTO-TC-PBI19-%'
ORDER BY id DESC;
```

Untuk satu run, gunakan `WHERE id = <view_id> AND user_id = 30001` dengan ID aktual. Untuk TC05, gunakan `deleted_view_id` yang dicetak setelah assertion penghapusan; query berdasarkan ID tersebut harus menghasilkan 0 baris. Konfigurasi yang dibuat oleh TC02/03 dan diperbarui TC04 dipertahankan untuk demonstrasi.

### Audit khusus TC02 dan query pembanding

TC02 Dusk menggunakan SQLite lokal yang dibuat oleh `PBI19TestCase`, termasuk akun fixture lokal. Saat menekan Terapkan, JavaScript menyimpan `appliedFilters`. Ketika petugas mengganti tahun pada formulir tanpa menerapkannya, tombol Simpan Tampilan mengambil snapshot filter yang sebelumnya diterapkan. POST `/pemerintah/dashboard/tampilan` mengirim nama dan kelima nilai filter; controller mengambil pemilik dari sesi login, menormalisasi nama, memvalidasi hierarki, lalu membuat record melalui relasi `governmentDashboardViews()`.

Audit read-only tanggal 23 Desember 2026 menemukan dua record berbeda pada `terangdesa_uji_tim`:

| ID | User ID | Nama | Tahun | Kabupaten | Kecamatan | Desa | Kondisi |
| --- | ---: | --- | --- | --- | --- | --- | --- | --- |
| 1 | 2 | Tampilan Uji Tim | NULL | 3210 | NULL | NULL | NULL |
| 30001 | 30001 | AUTO-TC-PBI19-3884641db948ec46 | 2026 | 3278 | 32.78.01 | 32.78.01.1004 | unknown |

Record ID 1 tidak cocok dengan identitas akun fixture, nama, atau filter TC02. Asal pembuatannya tidak ditetapkan melalui audit ini. Record ID 30001 sudah tersedia sebelum audit terbaru dan seluruh filternya cocok dengan nilai default integration test pada audit sebelumnya. TC02 Dusk menampilkan `TC02_SQLITE_EVIDENCE` setelah memeriksa payload browser, HTTP 201, respons lima filter, ID record, pemilik, nama normal, timestamp, serta data SQLite. Pada skenario sebelumnya, tahun 2025 yang dipilih sesudah Terapkan tidak mengubah filter tersimpan tahun 2026. File SQLite sementara dibersihkan setelah test. Integration test mencetak `TIDB_FIXTURE` dengan bukti koneksi MySQL dan baris tersimpan setelah guard database dan assertion berhasil. Penulisan TiDB hanya dijalankan setelah persetujuan eksplisit.

Expected result TC02 integration test dengan skenario Banjaran adalah `user_id=30001`, `name=AUTO-TC-PBI19-<token> Dashboard Wilayah Banjaran`, `year=2026`, `kabupaten=3210`, `kecamatan=32.10.22`, `desa=32.10.22.2005`, `kondisi=belum_berlistrik`. Hasil aktual pada pengujian final adalah record baru ID 60002 dengan marker `AUTO-TC-PBI19-653e4b7b4806becb`, dan seluruh nilai tersebut sesuai pada SELECT independen.

Lima query berikut menggunakan nama schema database pengujian secara eksplisit. Query pertama menampilkan semua konfigurasi dan predikat berikutnya membatasi data yang diperiksa berdasarkan kebutuhan.

```sql
-- 1. Semua konfigurasi PBI-19
SELECT id, user_id, name, CAST(normalized_name AS CHAR) AS normalized_name,
       year, kabupaten, kecamatan, desa, kondisi, created_at, updated_at
FROM terangdesa_uji_tim.government_dashboard_views
ORDER BY id DESC;

-- 2. Konfigurasi akun fixture
SELECT * FROM terangdesa_uji_tim.government_dashboard_views
WHERE user_id = 30001 ORDER BY id DESC;

-- 3. Nama unik dari hasil satu run (ganti placeholder)
SELECT * FROM terangdesa_uji_tim.government_dashboard_views
WHERE user_id = 30001 AND name = '<nama unik dari TIDB_FIXTURE>'
ORDER BY id DESC LIMIT 1;

-- 4. Bandingkan setiap filter pada fixture dengan nilai input default
SELECT id, name,
       (CAST(normalized_name AS CHAR) = '<nama unik yang sudah dinormalisasi>') AS normalized_name_ok,
       (year <=> 2026) AS year_ok,
       (kabupaten <=> '3210') AS kabupaten_ok,
       (kecamatan <=> '32.10.22') AS kecamatan_ok,
       (desa <=> '32.10.22.2005') AS desa_ok,
       (kondisi <=> 'belum_berlistrik') AS kondisi_ok,
       (created_at IS NOT NULL AND updated_at IS NOT NULL) AS timestamp_ok
FROM terangdesa_uji_tim.government_dashboard_views
WHERE user_id = 30001 AND name = '<nama unik dari TIDB_FIXTURE>';

-- 5. Jumlah konfigurasi per pemilik
SELECT user_id, COUNT(*) AS jumlah_konfigurasi
FROM terangdesa_uji_tim.government_dashboard_views
GROUP BY user_id ORDER BY user_id;
```

Pada query pembanding, ganti tahun dan kode dengan input yang dipilih untuk run tersebut. `unknown` merupakan nilai filter yang mengacu pada kondisi master NULL. Nilai `NULL` pada kolom konfigurasi kondisi berarti semua kondisi, sehingga keduanya berbeda. Kolom hasil `*_ok` harus bernilai 1 untuk setiap nilai yang cocok.

Output PHPUnit `OK` menunjukkan seluruh assertion yang dijalankan lulus. `FAILURES` atau `ERRORS` menunjukkan langkah yang gagal dan perlu diperiksa. Status skipped atau blocked belum membuktikan hasil pengujian.

## Menjalankan PBI-09, PBI-10, PBI-19, dan PBI-20 bersama

```powershell
php artisan dusk --filter="PBI(09|10|19|20)"
```

Filter ini mencakup empat namespace PBI tersebut, termasuk template PBI-10 yang dilewati, regresi PBI-19, serta tes backend dan migration PBI-20. Untuk pemeriksaan cepat di Windows, set environment berikut sebelum menjalankan filter gabungan:

```powershell
$env:PPL_DUSK_HEADLESS = '1'
$env:PBI19_HEADLESS = '1'
$env:PBI20_HEADLESS = '1'
$env:PBI09_DEMO_PAUSE = '0'
$env:PBI10_DEMO_PAUSE = '0'
$env:PBI_GUI_DEMO = '0'
$env:DUSK_STEP_PAUSE = '0'
php artisan dusk --without-tty --filter="PBI(09|10|19|20)"
```

Gunakan PHP 8.3 dengan `pdo_sqlite`, Chrome/ChromeDriver yang kompatibel, dan aset Vite hasil build. Artisan Dusk membersihkan artefak Dusk lama pada awal eksekusi dan dapat menukar `.env` sementara jika `.env.dusk` tersedia. Gunakan salinan proyek terisolasi jika perlu mempertahankan artefak dan environment lokal. Jika hanya ingin melihat metode yang ditemukan, tambahkan `--list-tests`.

## Menjalankan satu file TC dengan PHPUnit

Jalankan perintah dari root proyek dengan PHP, dependensi Composer, Chrome, dan ChromeDriver
yang kompatibel. Aset Vite harus sudah dibangun dan `public/build/manifest.json` harus tersedia.
Pilih satu baris untuk menjalankan satu skenario. Nama kelas berada dalam namespace `Tests\Browser\PBI19` dan sama dengan nama file tanpa `.php`.

```powershell
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_04_MengubahKonfigurasiDashboardTest.php
php vendor/bin/phpunit --configuration phpunit.dusk.xml --do-not-cache-result tests/Browser/PBI19/TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php
```

## Menjalankan TC utama dengan konfigurasi demo

```powershell
php vendor/bin/phpunit --configuration tests/Browser/PBI19/phpunit.demo.xml --testsuite 'PBI-19 Demo'
```

## Menjalankan regresi dashboard

File regresi dipertahankan karena menguji kondisi yang belum sepenuhnya tercakup lima TC utama, termasuk galat API/tile, pemulihan viewport, pembaruan poligon, validasi filter, dan tampilan seluler. `GovernmentDashboardTest.php` dan `GovernmentDashboardViewTest.php` tetap tersedia untuk verifikasi perhitungan, validasi, kepemilikan, dan constraint. File tersebut merupakan pengujian pendukung di luar lima skenario demo.

Jalankan [PBI19DashboardRegressionTest.php](PBI19DashboardRegressionTest.php) secara terpisah dari lima TC demo. Regresi mencakup login, validasi filter, data terbaru, peta interaktif, pemulihan setelah galat, serta tampilan seluler.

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

Trait `PBI19TestCase` di [PBI19TestCase.php](PBI19TestCase.php) menyiapkan server Laravel lokal, ChromeDriver, dan fixture melalui `Tests\Support\StaffAccessFixture`. Fixture mencakup akun Pemerintah, wilayah, pengajuan PLTS beserta riwayat, dan konfigurasi dashboard tersimpan sesuai kebutuhan tiap TC. Bootstrap `tests/Support/IsolatedDuskApplication.php` mendaftarkan hanya koneksi SQLite uji sebelum provider Laravel dimuat, baik pada PHPUnit maupun server lokal.

Suite memakai file SQLite sementara `storage/framework/testing/pbi19-dusk-<token>.sqlite`. Skema dan fixture dibuat di SQLite tersebut setelah koneksi uji diperiksa. File database sementara dibersihkan setelah sesi uji. **TiDB tidak diakses atau diubah.** Tidak perlu mengubah `.env` atau menjalankan migration pada database proyek.

## Screenshot dan hasil browser

Lima TC demo melaporkan hasil lulus di terminal. Suite regresi juga menyimpan screenshot pada langkah tertentu di `tests/Browser/screenshots/PBI19-*.png`. Atur `DUSK_STEP_PAUSE` untuk jeda sebelum pengambilan screenshot regresi, dengan nilai default 2000 ms.

- Dusk menyimpan screenshot kegagalan di `tests/Browser/screenshots/failure-*.png`. Ini mengikuti pengaturan bawaan Dusk yang digunakan kelas dasar tes. Screenshot PBI-19 yang sudah ada di folder tersebut dapat berasal dari suite lama.
- Log konsol berada di `tests/Browser/console/`, dan sumber halaman di `tests/Browser/source/` jika Dusk merekamnya. Log ChromeDriver lokal berada di `storage/framework/testing/pbi19-chrome.log`.

## Skenario yang tersedia

| TC | Skenario | File pengujian | Cakupan | Status terakhir |
| --- | --- | --- | --- | --- |
| TC-PBI19-01 | Melihat Dashboard dan Menggunakan Filter | [TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php](TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php) | Buka dashboard sebagai Pemerintah, terapkan filter kabupaten, kecamatan, desa, tahun, serta kondisi listrik, lalu reset. Periksa jumlah pengajuan berubah dari 3 ke 2 dan kembali ke 3. | Lulus |
| TC-PBI19-02 | Menyimpan Konfigurasi Dashboard | [TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php](TC_PBI19_02_MenyimpanKonfigurasiDashboardTest.php) | Simpan filter yang sudah diterapkan walaupun draf filter telah berubah. Periksa konfigurasi milik petugas tersimpan dan nama duplikat ditolak. | Lulus |
| TC-PBI19-03 | Melihat dan Membuka Konfigurasi Tersimpan | [TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php](TC_PBI19_03_MelihatDanMembukaKonfigurasiTersimpanTest.php) | Buka daftar tampilan tersimpan, pilih konfigurasi tahun 2026, lalu periksa filter, periode, dan jumlah pengajuan yang dimuat. | Lulus |
| TC-PBI19-04 | Mengubah Konfigurasi Dashboard | [TC_PBI19_04_MengubahKonfigurasiDashboardTest.php](TC_PBI19_04_MengubahKonfigurasiDashboardTest.php) | Buka formulir edit, periksa nilai awal, lalu ubah nama, tahun, dan cakupan. Periksa database, pemilik, jumlah baris, persistensi setelah refresh, dan indikator setelah tampilan dibuka kembali. | Lulus |
| TC-PBI19-05 | Menghapus Konfigurasi Dashboard | [TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php](TC_PBI19_05_MenghapusKonfigurasiDashboardTest.php) | Batalkan penghapusan, lalu konfirmasi ulang. Periksa konfigurasi terhapus serta wilayah dan pengajuan tetap ada. | Lulus |

## Status verifikasi

Pada finalisasi 23 Desember 2026, enam TC integration test TiDB lulus dengan **156 assertion**, kemudian bukti record diperiksa dengan SELECT independen. Seluruh 27 metode Browser PBI-19 lulus dengan **701 assertion** pada SQLite sementara. Pada refactoring sebelumnya, rangkaian demo lama lulus dengan **7 metode, 171 assertion** pada fixture default dan ulang dengan tahun 2027 dan Kabupaten Bandung/Cimaung/Campakamulya. Tiga tes Feature CRUD, validasi input dan kepemilikan juga lulus dengan **62 assertion**. Catatan pengujian terdahulu ini tetap menjadi riwayat verifikasi.

Pada 22 Desember 2026, TC04 yang diperkuat lulus secara terpisah dengan **1 tes dan 21 assertion**. Seluruh folder Browser PBI19 lulus dengan **27 tes dan 677 assertion**. Suite Feature GovernmentDashboardTest dan GovernmentDashboardViewTest juga lulus dengan **35 tes dan 546 assertion**. Pengujian menggunakan SQLite terisolasi; Browser dijalankan headless. Penjelasan sumber data dan persiapan presentasi tersedia di [PBI19_REVIEW_DOSEN.md](../../../PBI19_REVIEW_DOSEN.md).

Pada 21 Desember 2026, filter `PBI19` melalui Artisan Dusk meluluskan **27 metode dan 657 assertion**. Cakupannya meliputi 7 metode dalam rangkaian demo lama dan 20 metode regresi dashboard. Filter individual TC-PBI19-01 juga lulus. Verifikasi berjalan di Chrome headless pada salinan proyek terisolasi.

Filter gabungan `PBI(09|10|19|20)` pada tanggal yang sama menemukan **72 metode**, dengan 71 lulus, satu template PBI-10 dilewati, dan 1.446 assertion. Daftar metode dalam laporan JUnit sama dengan seluruh hasil per PBI, tanpa metode dari PBI lain. Assertion dapat berbeda antara eksekusi terpisah dan gabungan karena pemeriksaan kondisi antarmuka dilakukan ulang selama menunggu.

Dengan jeda bawaan dan Chrome terlihat, **rangkaian demo lama dan 20 tes regresi PBI-19 lulus** dengan **472 assertion**. Delapan TC PBI-20 juga lulus dalam eksekusi yang sama, dengan durasi total sekitar 12 menit 37 detik. Jumlah assertion dapat berubah karena Dusk mengulang pemeriksaan teks saat menunggu hasil.

## Keterbatasan

- Peta memakai tile sintetis lokal. Suite tidak memverifikasi layanan peta daring atau nilai indikator produksi.
- Jumlah pengajuan `0` berasal dari filter tanpa pengajuan pada fixture. KK terlayani tetap ditampilkan sebagai **Belum tersedia** saat nilai API `NULL`.

### Hasil pilihan dinamis

- Manual Kadipaten: 7 test GUI, 195 assertion lulus; TC02 HTTP 201 dengan desa 32.10.13.2002.
- Random Sukadamai Tanah Sareal: 27 test GUI (termasuk regresi), 613 assertion lulus; TC02 HTTP 201 dengan desa 32.71.06.1007.
- Masing-masing mode: 6 integration test TiDB dan 156 assertion lulus. Bukti SELECT tersedia pada README integration test.

- Manual Bojonggede dari master utama: 7 test GUI, 202 assertion lulus. Enam integration test TiDB uji lulus dengan 156 assertion, termasuk konfigurasi TC02 ID 120001 tanpa menyalin master ke TiDB uji.

## GUI CRUD langsung ke TiDB uji (TC02–TC05)

Gunakan mode ini apabila demonstrasi harus menghasilkan record nyata di `terangdesa_uji_tim`. Master wilayah tetap disiapkan dengan reader SELECT-only `terangdesa`; tidak ada salinan master atau pengajuan ke database uji. Mode biasa tetap memakai SQLite, termasuk TC01 dan regresi dashboard.

```powershell
php tests/Integration/TiDB/prepare-pbi19-region.php
$env:APP_ENV = 'testing'
$env:GUI_TIDB_ENABLED = '1'
$env:TIDB_GUI_ACTOR_ID = '30002'
$env:DB_DATABASE = 'terangdesa_uji_tim'
$env:DB_DUSK_DATABASE = 'terangdesa_uji_tim'
$env:PBI20_HEADLESS = '0'
$env:PBI_GUI_DEMO = '0'
try {
    php vendor/bin/phpunit --configuration phpunit.dusk.xml --filter 'TC_PBI19_0[2-5]_' --do-not-cache-result tests/Browser/PBI19
} finally {
    Remove-Item Env:APP_ENV, Env:GUI_TIDB_ENABLED, Env:TIDB_GUI_ACTOR_ID, Env:DB_DATABASE, Env:DB_DUSK_DATABASE, Env:PBI20_HEADLESS, Env:PBI_GUI_DEMO
}
```

CRUD GUI memverifikasi actor berdasarkan ID, role `pemerintah`, status aktif, email `@example.test`, dan permission `dashboard.view`;
TC03-TC05 dapat memilih target secara eksplisit atau otomatis. Untuk target tertentu, set salah satu selector berikut sebelum menjalankan test:

```powershell
$env:PBI19_GUI_VIEW_ID = '12345'
# atau
$env:PBI19_GUI_VIEW_NAME = 'Nama Konfigurasi'
```

Jika selector tidak diisi, masing-masing TC memilih konfigurasi ber-marker `AUTO-TC-PBI19-GUI-*` dengan ID terbesar. Selector ID dan nama tidak boleh diisi bersamaan. ID 30002 hanya digunakan setelah pemeriksaan tersebut lulus. Alias `PBI19_GUI_TIDB` dan `TIDB_PBI19_ACTOR_ID` tetap diterima untuk kompatibilitas. Pilih class tertentu dengan mengganti filter, misalnya `TC_PBI19_02_MenyimpanKonfigurasiDashboardTest`. Gunakan PHP dengan `pdo_mysql` dan ChromeDriver yang sesuai.

Helper `PBI19TiDbGuiApplication.php` membatasi koneksi Laravel dan server browser ke target TLS yang diperiksa oleh `TiDbTestTarget`. Server loopback hanya menerima perubahan konfigurasi dengan marker unik run. Setiap TC dapat dijalankan sendiri; TC03–TC05 membuat konfigurasi awal melalui GUI dan memakai ID hasil pembuatannya. TC05 melakukan satu siklus simpan, buka, ubah, batal hapus dan konfirmasi hapus pada recordnya sendiri. Record TC02, TC03 dan TC04 sengaja dipertahankan sebagai bukti, termasuk record dari percobaan yang tidak lengkap. Tidak ada cleanup massal atau migration. Statistik dashboard berasal dari data TiDB uji aktual.

Bukti record tercetak sebagai `TC02_TIDB_EVIDENCE` atau `PBI19_GUI_TIDB`. Verifikasi menggunakan SQL Editor TiDB:

```sql
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi
FROM terangdesa_uji_tim.government_dashboard_views
WHERE user_id = 30001 AND name LIKE 'AUTO-TC-PBI19-GUI-%'
ORDER BY id DESC;
```

Untuk membuktikan penghapusan, periksa ID `deleted` dari output TC05 secara tersendiri.
### Bukti eksekusi GUI TiDB

| TC | ID record | Hasil terverifikasi |
| --- | --- | --- |
| 02 | 120016 | POST browser HTTP 201, filter Susukan tersimpan |
| 03 | 120017 | Dibuat dan dibuka kembali melalui browser |
| 04 | 120020 | Nama dan filter diperbarui dengan ID yang sama |
| 05 | 120018 | Dibuat, dibuka, diubah, dikonfirmasi hapus; SELECT tidak menemukan record |

Percobaan awal menemukan perbedaan pilihan tahun aktual dan timeout jaringan. Setelah penyesuaian, empat dari lima TC lulus dalam satu rangkaian (659 assertion termasuk TC04 yang terhenti saat koneksi TLS gagal). Pengulangan TC04 dan pemeriksaan kepemilikan pada rangkaian lama lulus 2 test, 250 assertion. Regresi SQLite rangkaian lama lulus 7 test, 201 assertion. SELECT independen mengonfirmasi record terbaru serta ketiadaan ID 120018; 12 record lama yang diperiksa tetap tersedia. TiDB utama tetap hanya dibaca lewat mekanisme persiapan master.
### Menjalankan TiDB GUI dengan Artisan Dusk di Windows

Jika memakai `php artisan dusk`, Laravel bisa membawa nilai `DB_DATABASE` dari environment aplikasi ke proses PHPUnit. Guard menghentikan koneksi bila nilainya berbeda dari database uji. Gunakan environment pengujian secara eksplisit; jangan mengubah `.env` atau guard:

```powershell
$env:APP_ENV = 'testing'
$env:DB_DATABASE = 'terangdesa_uji_tim'
$env:GUI_TIDB_ENABLED = '1'
$env:TIDB_GUI_ACTOR_ID = '30002'
$env:DB_DUSK_DATABASE = 'terangdesa_uji_tim'
try {
    php artisan dusk --env=testing --without-tty --filter='TC_PBI19_02_MenyimpanKonfigurasiDashboardTest'
} finally {
    Remove-Item Env:APP_ENV, Env:DB_DATABASE, Env:GUI_TIDB_ENABLED, Env:TIDB_GUI_ACTOR_ID, Env:DB_DUSK_DATABASE
}
```

Perintah Artisan tersebut telah diverifikasi dengan PHP 8.3: 1 test, 105 assertion lulus dan HTTP 201 dengan record TiDB ID 120022. `--without-tty` menghindari peringatan TTY Windows.
### Verifikasi setelah pengurangan rangkaian demo

Lima file TC utama (enam metode) berhasil ditemukan. CRUD GUI TC02–TC05 menggunakan satu akun fixture, ID 30001, dan lulus **4 test, 512 assertion** pada `terangdesa_uji_tim`. Regresi SQLite TC01–TC05 lulus **6 test, 186 assertion**. Regresi kepemilikan API tetap tersedia secara terpisah.

| TC | ID record TiDB | Hasil |
| --- | --- | --- |
| 02 | 180001 | Simpan konfigurasi Kedungwaringin melalui GUI |
| 03 | 180002 | Baca dan buka konfigurasi |
| 04 | 180003 | Ubah nama dan filter pada ID semula |
| 05 | 180004 | Simpan, buka, ubah, batal hapus, konfirmasi hapus; SELECT 0 baris |

SELECT independen menemukan ketiga record tersimpan, enam record GUI lama yang diperiksa, serta akun fixture kedua. Tidak ada record lama yang dihapus. Untuk seluruh CRUD memakai Artisan dalam environment uji yang sama:

```powershell
php artisan dusk --env=testing --without-tty --filter='TC_PBI19_0[2-5]_'
```
