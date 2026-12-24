# Pengujian GUI PBI-20 — Kandidat Prioritas Wilayah

PBI-20 memiliki tujuh file TC utama dengan 14 metode Laravel Dusk. Seluruh metode GUI menggunakan TiDB `terangdesa_uji_tim`. Pengujian hak akses, snapshot dan integritas master dari TC08 dipertahankan melalui `KandidatPrioritasBackendTest.php` dan `KandidatPrioritasMigrationTest.php`.

## Persiapan satu kali per sesi PowerShell

Pastikan aset Vite sudah dibangun, Chrome/ChromeDriver kompatibel, serta konfigurasi TiDB pada `.env.testing` dan sertifikat CA tersedia.

```powershell
$env:APP_ENV = 'testing'
$env:DB_DATABASE = 'terangdesa_uji_tim'
$env:DB_DUSK_DATABASE = 'terangdesa_uji_tim'
$env:GUI_TIDB_ENABLED = '1'
$env:TIDB_GUI_ACTOR_ID = '30002'
$env:PBI20_HEADLESS = '1' # 0 untuk melihat Chrome
$env:PBI_GUI_DEMO = '0' # 1 untuk demonstrasi dengan jeda
```

Akun 30002 adalah akun Pemerintah fixture yang telah diverifikasi. Jika memakai akun fixture lain, ganti ID dengan akun aktif berawalan `AUTO-TC-PBI20-` dan email domain `example.test`. Variabel sesi tersebut menjaga Artisan, runner, dan aplikasi browser pada lingkungan pengujian. Kredensial berasal dari `.env.testing`.

## Menjalankan TC secara mandiri

Pilih satu perintah. Jalankan secara berurutan karena daftar kandidat bersifat global dan database digunakan bersama.

```powershell
php artisan dusk --filter="TC_PBI20_01_MelihatDaftarKandidatTest"
php artisan dusk --filter="TC_PBI20_02_MencariWilayahTest"
php artisan dusk --filter="TC_PBI20_03_MenambahkanKandidatWilayahTest"
php artisan dusk --filter="TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest"
php artisan dusk --filter="TC_PBI20_05_MengelolaCatatanPertimbanganTest"
php artisan dusk --filter="TC_PBI20_06_MengubahUrutanPrioritasTest"
php artisan dusk --filter="TC_PBI20_07_MengeluarkanKandidatTest"
```

Pada Windows, `--without-tty` dapat ditambahkan untuk menghindari peringatan TTY. `--env=testing` juga dapat ditambahkan secara eksplisit. Jika guard menolak target, periksa konfigurasi testing dan koneksi TLS sebelum menjalankan ulang.

## Infrastruktur dan fixture

- `PBI20TiDbApplication.php` menggunakan PDO non-persistent, maksimal tiga percobaan koneksi, dan memasang reconnector Laravel yang membuat ulang PDO TLS untuk koneksi baca/tulis. Helper juga memverifikasi nama database, versi TiDB, cipher TLS, serta sertifikat.
- `PBI20DuskSupport.php` menyediakan autentikasi, pemeriksaan koneksi dari browser, penantian state DOM, navigasi halaman langsung berdasarkan posisi aktual, dan pembatasan mutasi melalui router loopback.
- `BuildsCandidateFixture.php` memilih wilayah autentik secara deterministik. Pencarian duplicate TC02 menggunakan kandidat yang sudah ada untuk pembacaan, sedangkan penambahan memilih master yang belum menjadi kandidat.
- `TracksCandidateFixture.php` menyimpan posisi awal, ID kandidat dan pengajuan yang dibuat, riwayat setelah skenario, serta posisi setelah fixture dipulihkan.
- Setiap fixture yang baru dibuat melalui runner atau browser dilacak berdasarkan ID. Kandidat sementara dilepas hanya jika merupakan bagian ekor daftar milik metode tersebut. Jika ada kandidat bersama yang berpotensi terdampak, pelepasan ditolak dan bukti tetap tersedia.
- Pengajuan, bukti, akun, dan profil baru juga dilepas berdasarkan ID milik metode dan identitas fixture. Foto berada pada disk lokal artefak pengujian. Master wilayah hanya dibaca.
- Autocomplete memuat katalog kandidat melalui satu request, sedangkan pencarian wilayah menyertakan state hasil, kata kunci, dan halaman agar assertion menunggu respons terbaru.

Backend dan migration test menggunakan SQLite `:memory:` terisolasi. Jalankan terpisah melalui:

```powershell
php vendor/bin/phpunit -c phpunit.dusk.xml --filter=KandidatPrioritasBackendTest tests/Browser/PBI20/KandidatPrioritasBackendTest.php
php vendor/bin/phpunit -c phpunit.dusk.xml --filter=KandidatPrioritasMigrationTest tests/Browser/PBI20/KandidatPrioritasMigrationTest.php
```

## Hasil eksekusi aktual, 23 Desember 2026

Setiap class dijalankan sendiri melalui Artisan Dusk. TC01 juga dijalankan ulang dengan format perintah tanpa opsi tambahan.

| TC | PASS | FAIL | Assertion | Durasi |
| --- | ---: | ---: | ---: | ---: |
| TC01 | 2 | 0 | 53 | 22,54 s |
| TC02 | 3 | 0 | 137 | 129,67 s |
| TC03 | 1 | 0 | 83 | 53,68 s |
| TC04 | 5 | 0 | 551 | 192,44 s |
| TC05 | 1 | 0 | 63 | 59,49 s |
| TC06 | 1 | 0 | 69 | 59,59 s |
| TC07 | 1 | 0 | 52 | 29,13 s |
| **Total** | **14** | **0** | **1008** | **546,54 s** |

Regresi backend menghasilkan 5 test lulus (77 assertion). Regresi migration menghasilkan 7 test lulus (69 assertion).

Percobaan TC02 sebelum perbaikan mengalami kegagalan pemilihan fixture dan timeout pemuatan daftar. Setelah fixture, sinkronisasi DOM, dan autocomplete diperbaiki, ketiga metode berhasil dijalankan ulang bersama dalam class TC02.

### Bukti koneksi dan perubahan data

Keluaran `PBI20_PREFLIGHT`, `PBI20_RUNNER`, dan `PBI20_BROWSER` memuat database aktual `terangdesa_uji_tim`, server `8.0.11-TiDB-v8.5.3-serverless`, dan cipher `TLS_AES_128_GCM_SHA256`.

| TC | Kandidat awal → sesudah skenario → selesai | ID kandidat yang dibuat pada eksekusi lulus | Bukti |
| --- | --- | --- | --- |
| TC01 | 137 → 137 → 137 | — | Daftar dan KPI sama dengan query aktual |
| TC02 | 137 → 138/139 → 137 | 240003, 240004, 240005 | Pencarian dan pilihan lintas halaman |
| TC03 | 137 → 138 → 137 | 240006 | HTTP 201 dan 409, satu riwayat penambahan |
| TC04 | 137 → 139/138/140 → 137 | 240007–240012 | Pengajuan, dokumentasi, status dan riwayat fixture |
| TC05 | 137 → 138 → 137 | 240013 | Perlu peninjauan; Peninjauan telah dijadwalkan |
| TC06 | 137 → 140 → 137 | 240014–240016 | Tiga pertukaran, enam riwayat |
| TC07 | 137 → 138 → 137 | 240017, 240018 | Kandidat 240017 dikeluarkan; kandidat 240018 berpindah ke posisi 138 |

Bukti lengkap per metode berada di direktori sementara OS (`$env:TEMP`). Masing-masing direktori menyimpan file `*-evidence.json`, yang memuat posisi awal, posisi sesudah skenario, baris kandidat, riwayat, pengajuan, ID akun dan profil fixture, serta posisi setelah pelepasan fixture. `requests.jsonl` memuat status HTTP dan durasi request browser.

| TC | Direktori artefak |
| --- | --- |
| TC01 | `pbi20-dusk-10d4a6f23ea989ec5652e3aa-artifacts` |
| TC02 | `pbi20-dusk-b8689bf71e858c20b30de1ef-artifacts` |
| TC03 | `pbi20-dusk-7d54251a064d5b35ad6cab02-artifacts` |
| TC04 | `pbi20-dusk-4857871fa9cffb4d19787fd3-artifacts` |
| TC05 | `pbi20-dusk-09b10b05350e6b4ec4d78d03-artifacts` |
| TC06 | `pbi20-dusk-0594b36361cb01457d38d88d-artifacts` |
| TC07 | `pbi20-dusk-4e4f5a840246b9581c2e70e5-artifacts` |

Pemeriksaan SELECT independen setelah TC07 menemukan 137 kandidat dengan 137 posisi unik (1–137), 172 riwayat, 194 master wilayah, 45 wilayah bebas potensial, dan 24 akun Pemerintah fixture aktif. Pemetaan ID dan posisi seluruh kandidat awal identik dengan hasil akhir. Tidak ada kandidat maupun riwayat fixture ID 240001–240018 dan pengajuan fixture ID 330001–330024 yang tersisa pada TiDB uji. Pemeriksaan ID fixture tambahan juga menghasilkan nol baris tersisa untuk empat pengguna, satu profil, penugasan dan izin profil, bukti, riwayat status, verifikasi, penugasan inspeksi, dan tindak lanjut pengajuan.

Untuk pemeriksaan manual, gunakan query read-only berikut.

```sql
SELECT id, wilayah_id, posisi, nama_wilayah_snapshot, catatan_pertimbangan
FROM terangdesa_uji_tim.kandidat_prioritas ORDER BY posisi;

SELECT id, kandidat_id, user_id, jenis_aktivitas, waktu_aktivitas, data_sebelum, data_sesudah
FROM terangdesa_uji_tim.riwayat_kandidat_prioritas ORDER BY id DESC;
```

PHP CLI 8.2.12 pada komputer pengujian masih menampilkan peringatan OpenSSL dimuat dua kali. Semua metode di atas tetap menyelesaikan verifikasi TLS dan lulus.
