# SCRUM-23 · PBI-18 · Notifikasi status pengajuan

Daftar ini mengikuti 12 ID dan judul dari Jira SCRUM-23, ditambah TC-18-13 untuk membuat satu pengajuan per percobaan dari satu akun warga tetap. Jalankan perintah dari folder proyek. TC-18-01 sampai TC-18-12 membuat akun dan data sendiri; TC-18-13 memakai ulang akun warga tetap di `terangdesa_uji_tim`. Hasilnya tetap tersedia di TiDB. TC-18-01, TC-18-08, dan TC-18-09 juga membuka halaman **Tindak lanjut pengajuan** untuk mencoba perubahan status.

Setiap filter membuka Chrome dan menampilkan penjelasan langkah di terminal. Aksi berikutnya menunggu 3 detik, dan layar terakhir terlihat selama 5 detik. Cara mengatur durasi tersedia di [panduan demo Dusk](test-cases-pbi15.md#menjalankan-tes-untuk-demo).

## Membuka kembali hasil Dusk

Gunakan [server review dan mode kredensial otomatis](test-cases-pbi15.md#membuka-kembali-hasil-dusk-di-website). Aktifkan `$env:DUSK_REVIEW_CREDENTIALS = '1'` sekali di PowerShell sebelum menjalankan Dusk. Setelah tes berhasil, login memakai email dan password warga dari terminal ke http://127.0.0.1:8001/login, lalu buka `/notifikasi`. Akun warga lain juga ditampilkan untuk TC-18-05 dan TC-18-12; TC-18-10 tetap mendapat akun meskipun tidak membuat pengajuan. Untuk hasil lama yang password-nya hilang, gunakan `dusk:review-account` sebagai cadangan.

## Setup TiDB untuk PBI-18

Contoh integrasi [FollowUpNotificationDuskTest](../tests/Integration/Tidb/FollowUpNotificationDuskTest.php) memakai [setup bersama PBI-15 dan PBI-18](test-cases-pbi15.md#memakai-setup-tidb-pada-skenario-lain). Contoh ini membuat pengajuan baru, menerapkan perubahan, membuka notifikasi sebagai warga, dan menyimpan hasilnya di TiDB. Contoh integrasi berada di luar daftar 12 skenario Jira berikut.

```powershell
php artisan dusk --filter=test_tindak_lanjut_dan_notifikasi_tersimpan_di_tidb tests/Integration/Tidb/FollowUpNotificationDuskTest.php
```

## TC-18-01 · Buat notifikasi dari perubahan status sah

**Sebelum mulai** — Warga punya pengajuan **Diajukan** dengan hasil akhir **Layak**. Kotak masuknya kosong.

1. Sebagai petugas, buka **Tindak lanjut pengajuan**.
2. Pilih **Diverifikasi**, klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi.
3. Masuk sebagai warga, buka **Riwayat**, lalu klik **Kotak Masuk**.

**Yang harus terlihat** — Pengajuan menjadi **Diverifikasi**. Ada satu riwayat dan satu notifikasi **Belum dibaca** dengan nomor pengajuan dan status yang benar.

`php artisan dusk --filter=test_tc_18_01_valid_change_creates_notification`

## TC-18-02 · Lihat daftar, detail, dan tautan pengajuan

**Sebelum mulai** — Warga punya dua notifikasi, **PLTS-UJI-1 · Diverifikasi** pukul 16.00 WIB dan **PLTS-UJI-2 · Ditolak** pukul 17.00 WIB (data fixture masing-masing 09.00 dan 10.00 UTC).

1. Buka **Kotak Masuk** dan cek notifikasi pukul 17.00 WIB ada di atas dan pukul 16.00 WIB tampil di bawahnya.
2. Buka **PLTS-UJI-2 · Ditolak** dan cek waktunya.
3. Klik **Lihat Pengajuan**.

**Yang harus terlihat** — Detail notifikasi menampilkan **Ditolak** dan waktu 17.00 WIB. Tautannya membuka **PLTS-UJI-2**.

`php artisan dusk --filter=test_tc_18_02_lists_newest_and_links_correct_submission`

## TC-18-03 · Tandai sudah dibaca

**Sebelum mulai** — Warga punya dua notifikasi yang belum dibaca.

1. Buka **Kotak Masuk** dan cek tulisan **2 belum dibaca**.
2. Buka notifikasi pertama lalu klik **Tandai Dibaca**. Muat ulang halaman.
3. Kembali ke kotak masuk dan periksa notifikasi kedua. Tes server terpisah mengulang aksi baca pada notifikasi pertama.

**Yang harus terlihat** — Notifikasi pertama tetap **Sudah dibaca**. Notifikasi kedua masih **Belum dibaca** dan penghitung menjadi 1. Mengulang klik tidak mengubah waktu baca pertama.

`php artisan dusk --filter=test_tc_18_03_read_persists_and_updates_count`

## TC-18-04 · Hapus notifikasi dengan konfirmasi

**Sebelum mulai** — Warga punya satu notifikasi belum dibaca untuk pengajuan **Diverifikasi**.

1. Buka notifikasi, klik **Hapus**, lalu batalkan. Kembali ke kotak masuk dan cek notifikasi masih ada.
2. Buka lagi, klik **Hapus**, lalu konfirmasi.
3. Coba buka tautan notifikasi lama, lalu cek pengajuan dari **Riwayat pengajuan**.

**Yang harus terlihat** — Kotak masuk kosong dan penghitung nol. Tautan lama ditolak. Status dan riwayat pengajuan masih ada.

`php artisan dusk --filter=test_tc_18_04_cancel_and_confirm_delete`

## TC-18-05 · Cegah akses ke notifikasi pengguna lain

**Sebelum mulai** — Warga A punya satu notifikasi belum dibaca. Warga B memakai akun lain.

1. Masuk sebagai B, buka **Kotak Masuk**, lalu coba buka tautan notifikasi milik A.
2. Tes server terpisah juga mencoba **Tandai Dibaca** dan **Hapus** sebagai B.
3. Masuk kembali sebagai A dan buka notifikasinya.

**Yang harus terlihat** — B tidak melihat notifikasi A dan semua percobaan akses ditolak. A masih melihat notifikasi **Belum dibaca**.

`php artisan dusk --filter=test_tc_18_05_other_resident_cannot_view_notification`

## TC-18-06 · Deduplikasi saat kejadian diproses ulang

**Sebelum mulai** — Pengajuan warga sudah berubah menjadi **Diverifikasi** dan riwayatnya tersimpan. Notifikasi belum dibuat.

1. Tes meminta aplikasi membuat notifikasi dari riwayat itu dua kali.
2. Masuk sebagai warga dan buka **Kotak Masuk**.

**Yang harus terlihat** — Hanya ada satu notifikasi **Diverifikasi** untuk riwayat itu. Angka belum dibaca bertambah satu.

`php artisan dusk --filter=test_tc_18_06_replayed_event_creates_one_notification`

## TC-18-07 · Kejadian ulang setelah notifikasi dihapus

**Sebelum mulai** — Warga punya satu notifikasi **Diverifikasi**.

1. Buka notifikasi, klik **Hapus**, lalu konfirmasi.
2. Tes mencoba membuat ulang notifikasi dari riwayat yang sama. Muat ulang **Kotak Masuk**.

**Yang harus terlihat** — Notifikasi yang sudah dihapus tidak muncul lagi. Angka belum dibaca tetap nol. Di database, notifikasi lama tetap bertanda dihapus.

`php artisan dusk --filter=test_tc_18_07_replay_after_delete_keeps_notification_hidden`

## TC-18-08 · Tidak membuat notifikasi jika status gagal berubah

**Sebelum mulai** — Pengajuan **Diperiksa** punya hasil akhir **Tidak layak**. Kotak masuk warga kosong.

1. Sebagai petugas, biarkan alasan penolakan kosong. Klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi.
2. Periksa pesan bahwa alasan harus diisi. Masuk sebagai warga dan buka **Kotak Masuk**.
3. Tes server terpisah juga mencoba perubahan yang dibatalkan saat penyimpanan.

**Yang harus terlihat** — Status tetap **Diperiksa** dan riwayat tidak bertambah. Kotak masuk tetap kosong.

`php artisan dusk --filter=test_tc_18_08_denied_transition_creates_no_notification`

## TC-18-09 · Dua perubahan berbeda untuk pengajuan yang sama

**Sebelum mulai** — Warga punya satu pengajuan **Diajukan** dengan hasil akhir **Layak**.

1. Sebagai petugas, simpan dan terapkan draf sampai pengajuan **Diverifikasi**.
2. Ulangi hingga pengajuan menjadi **Diproses**.
3. Masuk sebagai warga dan buka **Kotak Masuk**. Buka notifikasi perubahan pertama.

**Yang harus terlihat** — Ada dua notifikasi untuk pengajuan yang sama. **Diproses** muncul paling atas. Detail yang lebih lama masih menunjukkan **Diverifikasi**.

`php artisan dusk --filter=test_tc_18_09_two_changes_for_one_submission_stay_distinct`

## TC-18-10 · Kosong dan autentikasi

**Sebelum mulai** — Warga belum punya notifikasi.

1. Masuk dan buka **Kotak Masuk**.
2. Klik **Keluar**, lalu buka `/notifikasi` dari bilah alamat.
3. Masuk lagi dan buka **Kotak Masuk**.

**Yang harus terlihat** — Warga melihat **Kotak masuk kosong** dan **0 belum dibaca**. Saat belum masuk, alamat kotak masuk mengarah ke halaman login.

`php artisan dusk --filter=test_tc_18_10_empty_inbox_requires_login`

## TC-18-11 · Pulih setelah pemrosesan sementara gagal

**Sebelum mulai** — Status pengajuan sudah **Diverifikasi** dan riwayatnya sudah tersimpan.

1. Tes sengaja membuat penyimpanan notifikasi pertama gagal. Periksa status dan riwayat tetap ada.
2. Tes melepas pengaturan yang membuat penyimpanan gagal, lalu menjalankan `php artisan notifikasi-status:retry <ID riwayat>` dua kali.
3. Masuk sebagai warga dan buka **Kotak Masuk**.

**Yang harus terlihat** — Satu notifikasi berhasil dibuat dan tampil sebagai **Belum dibaca**. Percobaan ulang kedua tidak membuat notifikasi tambahan.

`php artisan dusk --filter=test_tc_18_11_retry_recovers_notification_after_failure`

## TC-18-12 · Jaga privasi isi dan tujuan tautan

**Sebelum mulai** — Warga A punya pengajuan dan notifikasi. Riwayat tiketnya berisi catatan khusus petugas.

1. Sebagai A, buka **Kotak Masuk** dan detail notifikasi. Cek catatan petugas tidak terlihat.
2. Klik **Lihat Pengajuan** dan cek nomor tiketnya.
3. Masuk sebagai warga B dan coba buka alamat pengajuan milik A.

**Yang harus terlihat** — Tautan membuka pengajuan yang benar untuk A. Catatan petugas tidak tampil pada notifikasi atau detail pengajuan. B ditolak.

`php artisan dusk --filter=test_tc_18_12_private_notes_stay_hidden_and_link_is_protected`

## TC-18-13 · Buat satu pengajuan menggunakan akun warga tetap

TC ini berjalan tanpa jeda demonstrasi agar data pengajuan cepat tersedia; tetap menunggu formulir dan unggahan selesai.

**Sebelum mulai** — Isi `DUSK_TC1813_PASSWORD` (minimal 12 karakter, pilih sendiri, jangan commit) di `.env` lokal. Pada percobaan pertama tes membuat akun `warga-tc1813@tim-uji.example.test` di TiDB uji tim; percobaan berikutnya memakai ulang email, ID, dan password yang sama. Tes tidak mengganti password. Pastikan konfigurasi R2 dapat mengunggah foto.

1. Login sebagai akun warga tetap melalui formulir login asli.
2. Isi lokasi, unggah satu PNG sintetis, buka ringkasan, centang pernyataan, lalu klik **Kirim pengajuan**.
3. Catat satu ID dan tiket baru dari terminal; pastikan tiket muncul di Riwayat.
4. Cek TiDB `terangdesa_uji_tim`: satu pengajuan baru berstatus `diajukan`, satu lokasi, satu foto dan satu riwayat `pengajuan_baru`. Belum ada notifikasi untuk pengajuan baru tersebut. Data lama milik akun tetap dibiarkan utuh.
5. Tidak membuat akun petugas, penugasan, hasil verifikasi, atau perubahan status otomatis. Penugasan dan verifikasi dilakukan sesuai alur aplikasi bila ingin melanjutkan pengajuan ini pada PBI-15 secara manual.

`php artisan dusk --filter=TC1813Test`

**Review database** — Salin ID pengajuan dari terminal dan ganti angka contoh:

```sql
SELECT id, user_id, nomor_tiket, status_terkini
FROM terangdesa_uji_tim.pengajuan_plts
WHERE id = 12345;
```

Periksa pula `lokasi_pengajuan`, `bukti_pengajuan`, `riwayat_status_pengajuan` dan `notifikasi` dengan ID tersebut. Login kembali di http://127.0.0.1:8001/login dengan email tetap dan password yang dipilih sendiri. Tidak perlu `dusk:review-account` untuk akun ini. Jika tes sebelumnya meninggalkan draf, selesaikan draf lewat web uji sebelum mengulang agar data lama tidak tertimpa. Jangan jalankan tes ini secara paralel pada akun yang sama.

## Hasil pengujian aktual

Catatan: hasil berikut berasal dari pengujian sebelum penyeragaman tampilan waktu WIB. TC-18-02 kini juga memeriksa konversi waktu daftar dan detail; jalankan ulang untuk memvalidasi hasil versi terbaru. Penyimpanan waktu database tetap UTC.

Dua belas filter awal dalam panduan ini lulus satu per satu dengan jendela Chrome terlihat dan hasil disimpan di `terangdesa_uji_tim`. Jeda dipersingkat khusus saat verifikasi. Tabel berikut mencatat percobaan yang lulus.

| ID | Hasil | Pemeriksaan | Bukti di TiDB |
|---|---|---:|---|
| TC-18-01 | Lulus | 8 | Pengajuan 150014 |
| TC-18-02 | Lulus | 9 | Pengajuan 150015, 150016 |
| TC-18-03 | Lulus | 9 | Pengajuan 150040, 150041 |
| TC-18-04 | Lulus | 12 | Pengajuan 150019 |
| TC-18-05 | Lulus | 9 | Pengajuan 150020, 150021 |
| TC-18-06 | Lulus | 6 | Pengajuan 150022 |
| TC-18-07 | Lulus | 6 | Pengajuan 150023 |
| TC-18-08 | Lulus | 9 | Pengajuan 150024 |
| TC-18-09 | Lulus | 9 | Pengajuan 150025 |
| TC-18-10 | Lulus | 7 | Akun warga 1451457 tanpa notifikasi |
| TC-18-11 | Lulus | 11 | Pengajuan 150026 |
| TC-18-12 | Lulus | 8 | Pengajuan 150027 |
| TC-18-13 | Belum dijalankan | — | ID akun tetap dan satu ID pengajuan baru tercetak saat tes |


## Feature test tambahan

`php artisan test --filter=StatusNotificationTest`

Hasil aktual di SQLite sementara: 6 tes lulus dengan 42 pemeriksaan.

Tes mencakup pengulangan aksi baca, akses langsung GET/PATCH/DELETE oleh warga lain, rollback setelah event dijadwalkan, penolakan ID riwayat ganda oleh database meski penerimanya berbeda, kegagalan insert yang dicatat di log dan pulih dengan retry, serta kompatibilitas notifikasi lama sesudah migrasi. Pemeriksaan notifikasi lama memverifikasi dua baris dengan ID riwayat kosong, akses pemilik, penolakan akun lain dan perubahan status baca.

## Demo sprint review

1. Di lingkungan uji, siapkan warga A dan pengajuan dengan hasil verifikasi final. Sebagai petugas yang ditugaskan, pilih **Diverifikasi · Konfirmasi verifikasi** di **Tindak lanjut pengajuan**. Klik **Simpan draf**, **Terapkan perubahan** dan konfirmasi.
2. Masuk sebagai A, pilih **Kotak Masuk**, dan tunjukkan pengajuan, status baru, waktu, serta penghitung belum dibaca.
3. Buka notifikasi, klik **Lihat Pengajuan**, lalu kembali dan klik **Tandai Dibaca**. Muat ulang dan tunjukkan status baca bertahan.
4. Klik **Hapus**, batalkan sekali, lalu konfirmasi percobaan kedua. Tunjukkan kotak masuk berubah dan pengajuan tetap ada di **Riwayat**.

## Skema dan pemrosesan ulang

TiDB sudah memiliki tabel `notifikasi` dengan `user_id`, `pengajuan_id`, `jenis`, `pesan`, dan `dibaca_pada`. Migration menambah `riwayat_status_id` yang boleh `NULL`, penanda `dihapus_pada`, dan indeks unik pada `riwayat_status_id`. Dengan demikian setiap ID riwayat hanya bisa dipakai sekali. Entri lama dengan nilai `NULL` tetap tampil dan detailnya memakai pesan asli. Skema lama tidak mencatat waktu kejadian sehingga tampilan tidak mengisi waktu buatan untuk entri tersebut.

Listener berjalan setelah commit PBI-15. Saat penyimpanan notifikasi gagal sementara, log mencatat ID riwayat. Setelah penyebabnya pulih, jalankan `php artisan notifikasi-status:retry <ID riwayat>`. Pemrosesan ulang aman untuk entri yang sudah dibaca atau dihapus. Dusk memakai hasil verifikasi final dari data uji. Database uji sudah memiliki kolom dan indeks notifikasi.
