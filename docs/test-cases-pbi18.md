# SCRUM-23 · PBI-18 · Notifikasi status pengajuan

Jalankan setiap perintah dari root Laravel. Setiap kelas Dusk di `tests/Browser/PBI18` menyiapkan akun dan datanya sendiri di SQLite sementara. TC-18-01, TC-18-08, dan TC-18-09 memakai halaman PBI-15 dengan hasil verifikasi fixture. Kasus lain memakai kejadian atau kondisi uji yang disebutkan masing-masing.

Setiap filter membuka Chrome dan menampilkan penjelasan langkah di terminal. Aksi berikutnya menunggu 3 detik, dan layar terakhir terlihat selama 5 detik. Cara mengatur durasi tersedia di [panduan demo Dusk](test-cases-pbi15.md#menjalankan-tes-untuk-demo).

## TC-18-01 · Notifikasi dari perubahan status sah

**Tujuan** — Warga menerima notifikasi setelah PBI-15 menyimpan perubahan.

**Akun dan data awal** — Warga A memiliki PLTS-UJI-1 berstatus Diajukan. Petugas Pemerintah aktif ditugaskan dan berizin tindak lanjut. Hasil final fixture mendukung kelanjutan. Kotak masuk A kosong.

1. Sebagai petugas, buka **Tindak lanjut pengajuan** untuk PLTS-UJI-1.
2. Periksa tujuan **Diverifikasi**, klik **Simpan draf**, lalu **Terapkan perubahan**, konfirmasi dan tunggu pesan berhasil.
3. Masuk sebagai A, buka **Riwayat**, lalu klik **Kotak Masuk**.

**Hasil yang diharapkan** — Status pengajuan Diverifikasi. Tepat satu entri riwayat dan satu notifikasi belum dibaca untuk A. Daftar menampilkan **PLTS-UJI-1 · Diverifikasi**.

`php artisan dusk --filter=test_tc_18_01_valid_change_creates_notification`

## TC-18-02 · Urutan, detail, dan tautan

**Tujuan** — Memastikan urutan terbaru dan tautan ke pengajuan yang tepat.

**Akun dan data awal** — Warga A memiliki dua tiket. Tes mencatat PLTS-UJI-1 menjadi Diverifikasi pukul 09.00 dan PLTS-UJI-2 menjadi Ditolak pukul 10.00, lalu memproses kedua kejadian.

1. Buka **Kotak Masuk** sebagai A.
2. Periksa **PLTS-UJI-2 · Ditolak** berada di atas **PLTS-UJI-1 · Diverifikasi**.
3. Klik **PLTS-UJI-2 · Ditolak**, lalu periksa waktu dan status di **Detail Notifikasi**.
4. Klik **Lihat Pengajuan**.

**Hasil yang diharapkan** — Detail menunjukkan status Ditolak dan perubahan tanggal 01/12/2026 pukul 10.00. Tautan membuka detail PLTS-UJI-2.

`php artisan dusk --filter=test_tc_18_02_lists_newest_and_links_correct_submission`

## TC-18-03 · Tandai dibaca

**Tujuan** — Memastikan waktu baca dan penghitung konsisten.

**Akun dan data awal** — Warga A memiliki dua notifikasi Diverifikasi yang belum dibaca.

1. Buka **Kotak Masuk** dan periksa angka **2 belum dibaca**.
2. Klik **PLTS-UJI-1 · Diverifikasi** lalu **Tandai Dibaca**.
3. Muat ulang detail. Klik **Kembali ke Kotak Masuk**, lalu buka **PLTS-UJI-2 · Diverifikasi**.
4. Feature test mengirim ulang aksi baca pada notifikasi pertama setelah waktu uji maju satu menit.

**Hasil yang diharapkan** — Notifikasi pertama tetap **Sudah dibaca**, penghitung **1 belum dibaca**, dan notifikasi kedua masih belum dibaca. Aksi ulang mempertahankan waktu baca awal.

`php artisan dusk --filter=test_tc_18_03_read_persists_and_updates_count`

## TC-18-04 · Batalkan dan konfirmasi hapus

**Tujuan** — Memastikan konfirmasi diperlukan dan riwayat pengajuan tetap tersedia.

**Akun dan data awal** — Warga A punya satu notifikasi belum dibaca untuk PLTS-UJI-1 berstatus Diverifikasi.

1. Buka **Kotak Masuk**, pilih **PLTS-UJI-1 · Diverifikasi**, klik **Hapus**, lalu batalkan dialog **Hapus notifikasi ini?**.
2. Klik **Kembali ke Kotak Masuk** dan periksa notifikasi masih tampil.
3. Buka notifikasi yang sama, klik **Hapus**, lalu konfirmasi.
4. Periksa kotak masuk, buka URL detail notifikasi lama, lalu buka detail pengajuan melalui riwayat.

**Hasil yang diharapkan** — Kotak masuk kosong, penghitung nol, tautan lama mendapat 404, dan status Diverifikasi bersama entri riwayat masih tersimpan.

`php artisan dusk --filter=test_tc_18_04_cancel_and_confirm_delete`

## TC-18-05 · Lindungi dari akun lain

**Tujuan** — Warga B tidak dapat melihat atau mengubah notifikasi milik A.

**Akun dan data awal** — Akun A memiliki satu notifikasi belum dibaca. Akun B tidak memiliki notifikasi. Feature test juga menyiapkan tiket terpisah milik B.

1. Masuk sebagai B dan buka **Kotak Masuk**, lalu coba buka URL detail notifikasi A.
2. Feature test mengirim langsung aksi **Tandai Dibaca** dan **Hapus** dari sesi B.
3. Masuk kembali sebagai A dan buka **PLTS-UJI-1 · Diverifikasi**.

**Hasil yang diharapkan** — Kotak masuk B kosong. Ketiga akses langsung mendapat 404 tanpa menampilkan data. A masih melihat notifikasi sebagai **Belum dibaca**.

`php artisan dusk --filter=test_tc_18_05_other_resident_cannot_view_notification`

## TC-18-06 · Event yang sama dikirim dua kali

**Tujuan** — Memastikan satu ID riwayat menghasilkan satu notifikasi.

**Akun dan data awal** — Warga A memiliki satu perubahan committed menjadi Diverifikasi. Belum ada notifikasi.

1. Tes memproses event untuk ID riwayat tersebut dua kali.
2. Masuk sebagai A dan buka **Kotak Masuk**.

**Hasil yang diharapkan** — Tepat satu **PLTS-UJI-1 · Diverifikasi**, satu baris di tabel notifikasi untuk ID riwayat itu, dan **1 belum dibaca**.

`php artisan dusk --filter=test_tc_18_06_replayed_event_creates_one_notification`

## TC-18-07 · Event diproses ulang setelah hapus

**Tujuan** — Notifikasi yang dihapus tetap tersembunyi setelah pemrosesan ulang.

**Akun dan data awal** — Warga A punya satu notifikasi dari satu riwayat committed.

1. Buka **Kotak Masuk** dan **PLTS-UJI-1 · Diverifikasi**.
2. Klik **Hapus** lalu konfirmasi. Periksa kotak masuk kosong.
3. Tes menjalankan `php artisan notifikasi-status:retry <ID riwayat>` untuk ID yang sama melalui Artisan. Muat ulang kotak masuk.

**Hasil yang diharapkan** — Daftar kosong, penghitung nol, dan tabel memiliki satu entri yang masih bertanda dihapus.

`php artisan dusk --filter=test_tc_18_07_replay_after_delete_keeps_notification_hidden`

## TC-18-08 · Transisi ditolak dan transaksi batal

**Tujuan** — Memastikan tindakan yang tidak tersimpan tidak menghasilkan notifikasi.

**Akun dan data awal** — PLTS-UJI-1 berstatus Diperiksa, hasil final fixture mendukung penolakan, petugas aktif berizin dan ditugaskan. Warga A belum punya notifikasi.

1. Sebagai petugas buka **Tindak lanjut pengajuan**, kosongkan alasan, klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi.
2. Periksa pesan **Isi alasan penolakan sebelum menerapkan draf.**
3. Masuk sebagai A dan buka **Kotak Masuk**.
4. Feature test terpisah menjadwalkan event dalam transaksi yang kemudian sengaja dibatalkan.

**Hasil yang diharapkan** — Pengajuan Dusk tetap Diperiksa tanpa riwayat baru. Dalam kedua tes jumlah notifikasi tetap nol. Feature test juga memeriksa status dan riwayat ikut kembali ke kondisi awal.

`php artisan dusk --filter=test_tc_18_08_denied_transition_creates_no_notification`

## TC-18-09 · Dua status baru untuk tiket yang sama

**Tujuan** — Memastikan dua ID riwayat berbeda menghasilkan dua notifikasi tersendiri.

**Akun dan data awal** — Warga A punya PLTS-UJI-1 berstatus Diajukan dengan hasil final fixture yang mendukung kelanjutan. Petugas aktif berizin dan ditugaskan.

1. Buka **Tindak lanjut pengajuan**. Untuk tujuan **Diverifikasi** lalu **Diproses**, masing-masing klik **Simpan draf**, **Terapkan perubahan** dan konfirmasi.
2. Masuk sebagai A dan buka **Kotak Masuk**.
3. Buka **PLTS-UJI-1 · Diverifikasi** dan periksa status yang ditampilkan.

**Hasil yang diharapkan** — **PLTS-UJI-1 · Diproses** berada di atas **PLTS-UJI-1 · Diverifikasi**. Penghitung dua. Detail notifikasi lama masih menampilkan Diverifikasi.

`php artisan dusk --filter=test_tc_18_09_two_changes_for_one_submission_stay_distinct`

## TC-18-10 · Kotak masuk kosong dan autentikasi

**Tujuan** — Warga baru melihat keadaan kosong dan pengunjung anonim dialihkan ke login.

**Akun dan data awal** — Warga A belum memiliki notifikasi.

1. Masuk sebagai A dan buka **Kotak Masuk**.
2. Klik **Keluar** lalu buka `/notifikasi` secara langsung.
3. Masuk kembali sebagai A dan muat ulang kotak masuk.

**Hasil yang diharapkan** — A melihat **Kotak masuk kosong.** dan **0 belum dibaca**. Pengunjung anonim diarahkan ke `/login`.

`php artisan dusk --filter=test_tc_18_10_empty_inbox_requires_login`

## TC-18-11 · Pulih setelah kegagalan sementara

**Tujuan** — Membuktikan retry memulihkan notifikasi tanpa mengubah status pengajuan atau membuat duplikat.

**Akun dan data awal** — Warga A memiliki tiket yang sudah committed menjadi Diverifikasi. Trigger SQLite uji menolak insert notifikasi pertama.

1. Tes memproses event dan memeriksa bahwa status dan riwayat sudah tersimpan. Feature test juga memastikan log merekam ID riwayat.
2. Tes melepas trigger uji, lalu menjalankan `php artisan notifikasi-status:retry <ID riwayat>` dua kali melalui Artisan.
3. Masuk sebagai A dan buka **Kotak Masuk**.

**Hasil yang diharapkan** — Tepat satu notifikasi muncul dengan **1 belum dibaca**.

`php artisan dusk --filter=test_tc_18_11_retry_recovers_notification_after_failure`

## TC-18-12 · Catatan internal dan tujuan tautan

**Tujuan** — Menjaga catatan internal dan memastikan pengajuan tetap terlindungi.

**Akun dan data awal** — A punya PLTS-UJI-1 dengan satu riwayat berisi catatan internal fixture. B adalah warga lain.

1. Masuk sebagai A, buka **Kotak Masuk** lalu **PLTS-UJI-1 · Diverifikasi**.
2. Periksa catatan internal tidak tampil, lalu klik **Lihat Pengajuan**.
3. Masuk sebagai B dan coba buka URL pengajuan yang sama.

**Hasil yang diharapkan** — Catatan internal tidak tampil di daftar, detail notifikasi, maupun detail pengajuan yang dibuka dari tautan. URL menuju PLTS-UJI-1 dan B mendapat 404.

`php artisan dusk --filter=test_tc_18_12_private_notes_stay_hidden_and_link_is_protected`

## TC-18-13 · Notifikasi lama tetap bisa dibuka setelah migration

**Tujuan** — Memastikan baris lama bertahan, bisa dibuka pemilik, dan hanya bisa diakses oleh pemilik.

**Akun dan data awal** — Warga A memiliki pengajuan PLTS-LAMA. Di tabel sebelum migration terdapat dua notifikasi milik A untuk tiket itu, satu belum dibaca dan satu sudah dibaca. B adalah warga lain.

1. Tes menjalankan migration pada SQLite sementara setelah kedua baris lama tersimpan. Periksa kedua baris masih ada dengan `riwayat_status_id = NULL`.
2. Sebagai B, coba buka URL **Detail Notifikasi** dari pemberitahuan lama milik A.
3. Sebagai A, buka **Kotak Masuk**. Periksa **PLTS-LAMA · Pemberitahuan** dan indikator **1 belum dibaca**. Buka pemberitahuan lama yang belum dibaca.
4. Periksa pesan asli tampil pada **Detail Notifikasi**. Klik **Tandai Dibaca** lalu muat ulang.

**Hasil yang diharapkan** — B mendapat 404. A dapat membuka pesan lama, mengubah statusnya menjadi **Sudah dibaca**, dan melihat **0 belum dibaca** setelah muat ulang.

`php artisan dusk --filter=test_tc_18_13_legacy_notification_is_accessible_after_migration`

## Feature test tambahan

`php artisan test --filter=StatusNotificationTest`

Tes mencakup pengulangan aksi baca, akses langsung GET/PATCH/DELETE oleh warga lain, rollback setelah event dijadwalkan, penolakan ID riwayat ganda oleh database meski penerimanya berbeda, serta kegagalan insert yang dicatat di log dan pulih dengan retry.

## Demo sprint review

1. Di lingkungan uji, siapkan warga A dan pengajuan dengan hasil verifikasi final. Sebagai petugas yang ditugaskan, pilih **Diverifikasi · Konfirmasi verifikasi** di **Tindak lanjut pengajuan**. Klik **Simpan draf**, **Terapkan perubahan** dan konfirmasi.
2. Masuk sebagai A, pilih **Kotak Masuk**, dan tunjukkan tiket, status baru, waktu, serta penghitung belum dibaca.
3. Buka notifikasi, klik **Lihat Pengajuan**, lalu kembali dan klik **Tandai Dibaca**. Muat ulang dan tunjukkan status baca bertahan.
4. Klik **Hapus**, batalkan sekali, lalu konfirmasi percobaan kedua. Tunjukkan kotak masuk berubah dan pengajuan tetap ada di **Riwayat**.

## Skema dan pemrosesan ulang

TiDB sudah memiliki tabel `notifikasi` dengan `user_id`, `pengajuan_id`, `jenis`, `pesan`, dan `dibaca_pada`. Migration menambah `riwayat_status_id` yang boleh `NULL`, penanda `dihapus_pada`, dan indeks unik pada `riwayat_status_id`. Dengan demikian setiap ID riwayat hanya bisa dipakai sekali. Entri lama dengan nilai `NULL` tetap tampil dan detailnya memakai pesan asli. Skema lama tidak mencatat waktu kejadian sehingga tampilan tidak mengisi waktu buatan untuk entri tersebut.

Listener berjalan setelah commit PBI-15. Saat penyimpanan notifikasi gagal sementara, log mencatat ID riwayat. Setelah penyebabnya pulih, jalankan `php artisan notifikasi-status:retry <ID riwayat>`. Pemrosesan ulang aman untuk entri yang sudah dibaca atau dihapus. Migration dan alur lengkap di TiDB masih perlu diuji bersama hasil final PBI-14.
