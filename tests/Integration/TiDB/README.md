# Integration test TiDB PBI-19 dan PBI-20

Suite ini terpisah dari `phpunit.xml`, `phpunit.dusk.xml` dan suite demo. Pengujian regresi SQLite tetap menjadi tempat pengujian penghapusan, pengurutan, rollback, dan kegagalan constraint. Suite TiDB memanggil API Laravel untuk menyimpan fixture yang dapat diperiksa setelah test selesai.

## Persiapan dan pengaman

- `TiDbTestTarget` membaca `.env.testing` langsung tanpa memuat `.env`. Target konfigurasi wajib `mysql`, `terangdesa_uji_tim`, host TiDB Cloud, port 4000, tanpa DB URL atau Unix socket. Nama database proses yang bertentangan juga ditolak.
- Koneksi TLS memakai CA yang valid dengan verifikasi sertifikat server. Jika path `isrg-root-x1.pem` dalam konfigurasi tidak tersedia pada mesin ini, CA yang sudah ada di `resources/certs/isrg-root-x1.pem` digunakan. Koneksi dihentikan bila CA tidak valid.
- Sebelum aplikasi Laravel di-bootstrap, PDO memverifikasi `SELECT DATABASE(), VERSION()` dan schema/unique index yang diperlukan. Aplikasi hanya mempunyai satu koneksi, `tidb_integration`. Sebelum POST API, guard memeriksa koneksi dan server lagi. Bootstrap aplikasi mengabaikan Dotenv dan menolak cache konfigurasi.
- Cache dan sesi memakai array, mail memakai array, dan disk R2 dialihkan ke direktori lokal. Tidak ada penghapusan, perubahan struktur, rollback, reset tabel atau seeding otomatis dalam suite ini.
- Penulisan fixture membutuhkan opt-in `TIDB_INTEGRATION_WRITE=1`. Jangan aktifkan sampai pengguna menyetujui eksekusi. Tidak ada akses ke database utama sebagai fallback.

### Pemeriksaan read-only

```powershell
php tests/Integration/TiDB/preflight.php
```

Pemeriksaan hanya membaca metadata dan identitas database. Pada 22 Desember 2026, preflight lulus: koneksi TLS ke `terangdesa_uji_tim` (TiDB v8.5.3-serverless), kolom tabel terkait, unique gabungan pemilik/nama normal PBI-19, serta unique wilayah dan posisi PBI-20 telah diverifikasi. CA yang tersedia dalam repo berlaku hingga 4 Juni 2035. Pemeriksaan negatif dengan variabel proses `DB_DATABASE=terangdesa` berhenti sebelum koneksi, exit code 1. Tidak ada fixture yang ditulis pada tahap persiapan.

## Fixture dan ruang lingkup

| PBI | Identitas dan prasyarat | Skenario persisten |
| --- | --- | --- |
| PBI-19 | Akun Pemerintah aktif khusus uji 30001 (profil 30001) dan 387301 (profil 2143351), keduanya berizin `dashboard.view` | TC01 dashboard/filter; TC02 POST; TC03 daftar dan detail; TC04 PUT; TC05 DELETE hanya untuk record yang dibuat sendiri; regresi kepemilikan API penolakan akses lintas pemilik melalui GET/PUT/DELETE. Semua metode memakai aplikasi dengan koneksi MySQL terverifikasi. |
| PBI-20 | Akun Pemerintah aktif khusus uji, nama berawalan `AUTO-TC-PBI20-`, email domain `example.test`; ID wilayah khusus yang belum menjadi kandidat, nama dan kode berawalan `AUTO-TC-PBI20-`, `created_by` harus sama dengan ID akun uji | POST penambahan kandidat dan catatan unik `AUTO-TC-PBI20-<token>`, assertion kandidat serta history, GET detail. |

Fixture akun dan wilayah disiapkan melalui runner provisioning terpisah setelah persetujuan. Suite integration test memeriksa identitas; tidak membuat atau mengubah akun, profil izin, wilayah, maupun pengajuan. Setiap eksekusi PBI-20 membutuhkan wilayah fixture yang masih belum menjadi kandidat. Jika tidak tersedia, eksekusi berhenti tanpa menulis kandidat.

PBI-20 menggunakan daftar global. `KandidatPrioritasService::tambah()` mengalokasikan `MAX(posisi) + 1` serta menulis riwayat pada transaksi yang sama. Operasi ini menambahkan anggota daftar tanpa memperbarui posisi kandidat lama. Test TiDB tidak memanggil endpoint pengurutan atau pengeluaran karena `keluarkan()` merapatkan seluruh daftar. Pengujian urutan dan pengeluaran tetap melalui SQLite. Hindari aktivitas paralel pada daftar kandidat selama demonstrasi untuk memudahkan interpretasi posisi global; test tidak mengklaim mengunci seluruh daftar terhadap sesi lain.

## Provisioning fixture setelah persetujuan

`provision-fixtures.php` membuat dua akun Pemerintah `AUTO-TC-PBI19-REVIEW` dan `AUTO-TC-PBI20-REVIEW`, profil khusus `AUTO-TC-PBI19-REVIEW` beserta izin `dashboard.view`, assignment kepada akun PBI-19, dan wilayah `AUTO-TC-PBI20-REVIEW` milik akun PBI-20. Kode wilayah dan nama profil telah diperiksa bebas benturan pada tahap rancangan. Password acak dibuat dengan `Illuminate\Hashing\BcryptHasher` (mekanisme bcrypt Laravel); password dan hash tidak dicetak atau disimpan dalam audit log.

Pada pemeriksaan read-only terakhir terdapat Admin aktif ID `1` pada database uji. ID tersebut belum dipilih atau disetujui sebagai pelaku. Runner memerlukan ID Admin yang disetujui secara eksplisit melalui `--admin-id` dan opt-in terpisah `TIDB_FIXTURE_WRITE=1`. Tidak ada pilihan Admin default.

Perintah berikut hanya dijalankan setelah persetujuan provisioning diberikan. Ganti placeholder ID dengan ID Admin yang telah disetujui. Jalankan dari root repository.

```powershell
$approvedAdminId = '<ID Admin yang disetujui>'
$env:TIDB_FIXTURE_WRITE = '1'
try {
    php tests/Integration/TiDB/provision-fixtures.php "--admin-id=$approvedAdminId"
} finally {
    Remove-Item Env:TIDB_FIXTURE_WRITE
}
```

Guard menolak nama database lain, CA yang tidak valid, Admin yang tidak aktif, skema atau unique index yang tidak lengkap, tabel fixture yang tidak mendukung transaksi, dan benturan identitas. Runner menggunakan satu PDO MySQL dengan TLS untuk semua operasi. Identitas diverifikasi sebelum transaksi dan diperiksa kembali di dalam transaksi. Baris Admin yang dipilih dikunci dan diperiksa ulang.

Seluruh penulisan menggunakan prepared INSERT dengan nama schema `terangdesa_uji_tim`. Profil baru langsung disimpan dengan keadaan akhir `ever_assigned=1`, `version=2` dan `name_key` dari `StaffPermissionCatalog::key()`. Payload audit mengikuti `AdminActivityRecorder`, `AdminActivityLog::FIELDS` dan `ProfileChange` dari aplikasi. Empat baris audit dibuat untuk dua `user.created`, satu `access.profile.created` dan satu `access.profile.assigned`, dengan ID Admin nyata yang sama. Runner tidak memanggil `StaffProfileManager::save()` karena metode itu mengeksekusi DELETE pada tabel izin.

Sebelum commit, runner memeriksa kedua akun, profil, assignment dan izin efektif, wilayah serta kepemilikan `created_by`, ketiadaan kandidat pada wilayah fixture, dan isi empat baris audit. Jika satu langkah gagal, transaksi di-rollback selama koneksi masih aktif. Jika commit atau rollback tidak dapat dikonfirmasi, runner menghentikan eksekusi; periksa database read-only sebelum mencoba kembali. Tidak ada retry otomatis, DDL, penghapusan data, ataupun perubahan posisi kandidat. Jika suatu fixture sudah ada, runner berhenti sebelum INSERT.

Setelah commit berhasil, terminal mencetak `TIDB_PROVISIONED` dengan ID Admin, kedua akun fixture, profil, wilayah, dan audit log. Gunakan nilai tersebut untuk verifikasi dan, setelah persetujuan pengujian terpisah, sebagai nilai variabel ID pada suite integration test. Runner tidak menjalankan integration test.

### Query verifikasi hasil provisioning

Jalankan pada database uji. Query ini tidak membaca password maupun hash.

```sql
SELECT DATABASE() AS database_aktif;

SELECT id, name, email, role, is_active
FROM terangdesa_uji_tim.users
WHERE email IN ('auto-tc-pbi19-review@example.test',
                'auto-tc-pbi20-review@example.test');

SELECT u.id AS user_id, p.id AS profile_id, p.name, p.name_key,
       p.is_active, p.ever_assigned, p.version, a.assigned_by, g.permission_code
FROM terangdesa_uji_tim.users u
JOIN terangdesa_uji_tim.staff_profile_assignments a ON a.user_id = u.id
JOIN terangdesa_uji_tim.staff_access_profiles p ON p.id = a.profile_id
JOIN terangdesa_uji_tim.staff_profile_permissions g ON g.profile_id = p.id
WHERE u.email = 'auto-tc-pbi19-review@example.test'
  AND u.role = 'pemerintah' AND u.is_active = 1 AND p.is_active = 1
  AND g.permission_code = 'dashboard.view';

SELECT w.id AS wilayah_id, w.kode_referensi, w.nama_wilayah, w.created_by,
       w.latitude, w.longitude, w.jumlah_kk_terdampak, k.id AS kandidat_id
FROM terangdesa_uji_tim.wilayah w
JOIN terangdesa_uji_tim.users u ON u.id = w.created_by
LEFT JOIN terangdesa_uji_tim.kandidat_prioritas k ON k.wilayah_id = w.id
WHERE w.kode_referensi = 'AUTO-TC-PBI20-REVIEW'
  AND u.email = 'auto-tc-pbi20-review@example.test';

SELECT id, actor_id, subject_id, subject_name, target_type, target_id,
       action, result, created_at
FROM terangdesa_uji_tim.admin_activity_logs
WHERE subject_name IN ('AUTO-TC-PBI19-REVIEW', 'AUTO-TC-PBI20-REVIEW')
  AND action IN ('user.created', 'access.profile.created', 'access.profile.assigned')
ORDER BY id;
```

Expected result setelah provisioning adalah dua akun aktif, satu profil dengan izin `dashboard.view` dan assigned_by Admin terotorisasi, satu wilayah yang `kandidat_id`-nya NULL, serta empat log sukses. Fixture awal telah tersedia. Jangan menjalankan provisioning ulang apabila akun dan wilayah sudah ada.

### Akun kedua khusus PBI-19 regresi kepemilikan API

Dengan persetujuan eksplisit pengguna atas Admin ID 1, `provision-pbi19-second-actor.php` telah dijalankan satu kali pada 23 Desember 2026. Hasilnya akun `AUTO-TC-PBI19-OWNER-SECOND`, ID **387301**, profil **2143351**, dan tiga audit log sukses ID 30001, 30002, 30003 (nomor ini adalah ID log, bukan ID konfigurasi). SELECT independen membuktikan assignment oleh Admin 1 dan izin `dashboard.view` aktif. Runner tambahan membuat akun dan profil miliknya sendiri dalam satu transaksi; tidak menggunakan ulang atau mengubah profil 30001. Tidak perlu melakukan provisioning ulang untuk menjalankan regresi kepemilikan API.

## Cara menjalankan setelah disetujui

Pastikan PHP dengan `pdo_mysql` dan `openssl`, CA tersedia, serta akun/wilayah fixture sudah disiapkan. Jalankan dari root repository. Variabel ID di bawah harus diisi dengan ID fixture yang sudah disetujui, bukan ID pengguna atau wilayah operasional.

```powershell
$env:TIDB_PBI19_ACTOR_ID = '<ID akun fixture PBI-19>'
$env:TIDB_PBI20_ACTOR_ID = '<ID akun fixture PBI-20>'
$env:TIDB_PBI20_REGION_ID = '<ID wilayah fixture khusus PBI-20>'
$env:TIDB_INTEGRATION_WRITE = '1'
php vendor/bin/phpunit --configuration tests/Integration/TiDB/phpunit.xml --filter PBI19TiDbTest
php vendor/bin/phpunit --configuration tests/Integration/TiDB/phpunit.xml --filter PBI20TiDbTest
Remove-Item Env:TIDB_INTEGRATION_WRITE
```

Jalankan kedua test sekaligus dengan menghilangkan `--filter` setelah persetujuan. `TIDB_FIXTURE` pada terminal memuat database, marker dan ID baris yang berhasil dibuat. Marker berbeda setiap run. Simpan marker dan hasil PHPUnit; baris fixture tetap ada setelah test, termasuk bila assertion setelah POST gagal. Tidak ada pembersihan otomatis.

## Query verifikasi di TiDB Cloud

Pastikan memilih database `terangdesa_uji_tim`. Query berikut hanya membaca data. Ganti marker contoh dengan nilai `TIDB_FIXTURE` dari terminal. Gunakan query akun hanya untuk melihat identitas ID dan penanda fixture, tanpa kredensial.

```sql
SELECT DATABASE() AS database_aktif;

SELECT v.id, v.user_id, v.name, v.year, v.kabupaten,
       v.kecamatan, v.desa, v.kondisi, v.created_at, v.updated_at
FROM government_dashboard_views AS v
JOIN users AS u ON u.id = v.user_id
WHERE v.name LIKE 'AUTO-TC-PBI19-%'
  AND u.name LIKE 'AUTO-TC-PBI19-%'
ORDER BY v.id DESC;

SELECT k.id, k.wilayah_id, k.posisi, k.nama_wilayah_snapshot,
       k.kode_referensi_snapshot, k.catatan_pertimbangan,
       r.user_id, r.jenis_aktivitas, r.waktu_aktivitas,
       r.data_sebelum, r.data_sesudah
FROM kandidat_prioritas AS k
JOIN riwayat_kandidat_prioritas AS r ON r.kandidat_id = k.id
JOIN users AS u ON u.id = r.user_id
WHERE k.catatan_pertimbangan LIKE 'AUTO-TC-PBI20-%'
  AND u.name LIKE 'AUTO-TC-PBI20-%'
ORDER BY k.id DESC, r.id;
```

Untuk satu run, ubah predikat marker menjadi equality menggunakan marker aktual. Hasil harus menampilkan konfigurasi PBI-19 milik akun uji dan satu riwayat `ditambahkan` untuk kandidat baru PBI-20. Query tidak mengubah data.

## Status pengujian

**PBI-19, 23 Desember 2026:** enam integration test TiDB berhasil dengan **156 assertion** pada skenario Banjaran. Pergantian `ACTIVE_SCENARIO` di file ke `bogor_sukra` juga menghasilkan **6 test, 156 assertion lulus** dengan perintah integration test yang sama, tanpa override skenario. Seluruh 27 metode Dusk juga lulus dengan 701 assertion pada pilihan aktif yang sama. PBI-20 masih mengikuti status pengujian sebelumnya. Data TiDB produksi tidak digunakan.

Jalankan kembali lima TC utama PBI-19 setelah persetujuan penulisan, menggunakan fixture yang sudah ada. Pilih `MODE`, `YEAR`, dan `MANUAL_REGION` di `tests/Support/PBI19TestData.php`. Jalankan `php tests/Integration/TiDB/prepare-pbi19-region.php` sekali sebelum rangkaian Dusk dan TiDB. Mode random memilih satu hierarki master utama `terangdesa` yang valid untuk rangkaian tersebut. Gunakan `--find=nama` untuk pencarian read-only. Koneksi PDO sumber hanya menjalankan SELECT yang telah ditentukan dan tidak diberikan kepada Laravel. Kedua suite membaca pilihan lokal yang sama. Master utama tidak disalin ke TiDB uji; TC01 memverifikasi statistik berdasarkan data aktual database uji, termasuk nol jika wilayah belum mempunyai data. Hanya konfigurasi milik akun fixture yang dibuat pada `terangdesa_uji_tim`.

```powershell
$env:TIDB_PBI19_ACTOR_ID = '30001'
$env:TIDB_INTEGRATION_WRITE = '1'
try {
    php vendor/bin/phpunit --configuration tests/Integration/TiDB/phpunit.xml --filter PBI19TiDbTest --exclude-group pbi19-ownership --do-not-cache-result
} finally {
    Remove-Item Env:TIDB_PBI19_ACTOR_ID, Env:TIDB_INTEGRATION_WRITE
}
```

Hasil terakhir: TC01 API 3 pengajuan, 1 wilayah terpetakan, 8 KK sasaran, 1 pengajuan selesai; TC02 record 60002; TC03 record 60003; TC04 record 60004 diperbarui menjadi tahun 2025 dengan empat filter cakupan NULL; TC05 record 60005 dikeluarkan hanya dari fixture test itu sendiri; regresi kepemilikan API record 60006 tetap milik 30001, GET/PUT/DELETE dari akun 387301 mendapat HTTP 404.

SELECT independen sesudah eksekusi memverifikasi hitungan 3/1 pada TC01 dan seluruh record tersebut. ID lama 30001 serta 60001 tetap utuh. Query lengkap dan hasil detail tersedia pada [README PBI-19](../../Browser/PBI19/README.md).

Run terbaru Bogor Sukra menghasilkan TC01 dengan 3 pengajuan, 1 wilayah terpetakan, 3 KK sasaran, dan 0 pengajuan selesai; TC02 ID 60007; TC03 ID 60008; TC04 ID 60009 diperbarui sesuai skenario; TC05 hanya ID 60010 dihapus; regresi kepemilikan API ID 60011 tetap milik akun 30001 setelah penolakan GET/PUT/DELETE dari akun 387301. SELECT independen memverifikasi seluruh filter baru, timestamp regresi kepemilikan API tetap sama, ID 60010 tidak ditemukan, serta seluruh enam record lama tetap utuh. Bukti ini berasal dari mekanisme skenario lama. Pilihan saat ini menggunakan MODE dan persiapan wilayah sebagaimana dijelaskan di atas.

### Verifikasi pemilihan wilayah dinamis

Kedua mode telah diuji melalui API aplikasi di `terangdesa_uji_tim`: manual Kadipaten (`3210`, `32.10.13`, `32.10.13.2002`) dan random Sukadamai, Tanah Sareal (`3271`, `32.71.06`, `32.71.06.1007`). Masing-masing menghasilkan 6 test dan 156 assertion lulus. Kondisi master keduanya NULL sehingga filter `unknown`; tahun 2026.

| TC | Manual | Random |
| --- | --- | --- |
| 01 | Master 60001, 0 pengajuan | Master 90011, 0 pengajuan |
| 02 | 90001 | 90006 |
| 03 | 90002 | 90007 |
| 04 | 90003, diperbarui | 90008, diperbarui |
| 05 | 90004, dihapus | 90009, dihapus |
| Regresi kepemilikan API | 90005, terlindungi | 90010, terlindungi |

SELECT independen mengonfirmasi nama serta filter, kedua ID TC05 tidak ditemukan dan sepuluh record lama tetap tersedia. TC04 menguji perubahan ke tahun 2025 dengan cakupan semua wilayah. Kedua regresi kepemilikan API memperoleh HTTP 404 untuk GET/PUT/DELETE akun lain.

```sql
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi
FROM terangdesa_uji_tim.government_dashboard_views
WHERE id BETWEEN 90001 AND 90010
ORDER BY id;
```

### Verifikasi master dari database utama

Audit SELECT pada `terangdesa.wilayah` menemukan 5.311 baris, dengan 5.309 wilayah yang cocok dengan katalog dashboard dan kondisi yang valid. Sumber Bojonggede ID 285 (`32.01.13.2009`) tersedia di master utama, tetapi tidak ada di master `terangdesa_uji_tim`. Mode manual berhasil menyimpan konfigurasi melalui API tanpa menyalin wilayah atau pengajuan ke database uji. Enam integration test lulus dengan 156 assertion. Tujuh metode GUI lulus dengan 202 assertion di SQLite. TC01 menggunakan statistik aktual TiDB uji (0 pengajuan, 0 KK sasaran untuk cakupan tersebut). TC02 ID 120001, TC03 ID 120002, TC04 ID 120003, TC05 hanya menghapus ID 120004, dan regresi kepemilikan API ID 120005 menolak akses akun lain.

```sql
SELECT id, user_id, name, year, kabupaten, kecamatan, desa, kondisi
FROM terangdesa_uji_tim.government_dashboard_views
WHERE id BETWEEN 120001 AND 120005
ORDER BY id;
```

Sumber master menggunakan akun aplikasi dari `.env` dalam reader PDO terpisah dengan query SELECT tetap dan TLS tervalidasi. Hak akses SELECT-only di tingkat akun database belum diverifikasi; reader tidak memberikan koneksinya kepada Laravel maupun TC. Semua operasi persisten TC tetap melewati guard `terangdesa_uji_tim`.
Regresi kepemilikan API dipertahankan terpisah dari lima TC utama. Jalankan dengan `--group pbi19-ownership` dan dua akun fixture yang sudah tersedia. CRUD GUI hanya memerlukan akun 30001.

```powershell
$env:TIDB_PBI19_ACTOR_ID = '30001'
$env:TIDB_PBI19_SECOND_ACTOR_ID = '387301'
$env:TIDB_INTEGRATION_WRITE = '1'
try {
    php vendor/bin/phpunit --configuration tests/Integration/TiDB/phpunit.xml --group pbi19-ownership --do-not-cache-result
} finally {
    Remove-Item Env:TIDB_PBI19_ACTOR_ID, Env:TIDB_PBI19_SECOND_ACTOR_ID, Env:TIDB_INTEGRATION_WRITE
}
``` 
