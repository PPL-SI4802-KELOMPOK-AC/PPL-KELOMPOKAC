# SCRUM-20 · PBI-15 · Tindak lanjut pengajuan

Daftar ini mengikuti 12 ID dan judul pada bagian 7 PDF ekspor Jira SCRUM-20. Setiap skenario punya satu file `TC15xxTest.php` di [tests/Browser/PBI15](../tests/Browser/PBI15) dan data uji SQLite yang dibuat sendiri. Jalankan filter dari folder proyek.

| Status awal | Hasil verifikasi yang diperlukan | Tindakan petugas | Status akhir | Alasan wajib atau opsional |
|---|---|---|---|---|
| `diajukan` atau `diperiksa` | Final, mendukung kelanjutan | Konfirmasi verifikasi | `diverifikasi` | Catatan petugas opsional |
| `diajukan` atau `diperiksa` | Final, mendukung penolakan | Tolak pengajuan | `ditolak` | Wajib |
| `diverifikasi` | Final, mendukung kelanjutan | Mulai tindak lanjut | `diproses` | Catatan petugas opsional |
| `diproses` | Final, mendukung kelanjutan | Selesaikan tindak lanjut | `selesai` | Catatan petugas opsional |

Hasil kosong atau draf mengunci tindakan. `ditolak` dan `selesai` mengakhiri alur.

## Menjalankan tes untuk demo

Perintah `php artisan dusk --filter=...` di setiap skenario membuka jendela Chrome. Terminal menampilkan langkah sebelum aksi dijalankan. Secara bawaan, aksi berikutnya menunggu 3 detik, isian diketik bertahap, dan hasil terakhir terlihat selama 5 detik sebelum Chrome ditutup.

Untuk memberi waktu lebih panjang saat presentasi di PowerShell, atur jeda dalam milidetik lalu jalankan skenario yang ingin ditunjukkan.

```powershell
$env:DUSK_STEP_PAUSE = '5000'
$env:DUSK_RESULT_PAUSE = '8000'
php artisan dusk --filter=test_tc_15_03_ubah_draf_tindak_lanjut
```

Untuk pengujian cepat tanpa jendela Chrome, set `$env:PPL_DUSK_HEADLESS = '1'`. Untuk menampilkan Chrome kembali, jalankan `Remove-Item Env:PPL_DUSK_HEADLESS`.

## Demo sprint review

Untuk mengaktifkan penyimpanan draf pada basis data tujuan, jalankan migrasi ini satu kali setelah memastikan lingkungan yang dipilih. Dusk menyiapkan SQLite sendiri.

```sh
php artisan migrate --path=database/migrations/2026_12_22_000001_create_tindak_lanjut_pengajuan.php
```

1. Gunakan pengajuan uji yang ditugaskan kepada petugas berizin verifikasi dan tindak lanjut. Buka **Antrean pemeriksaan**, **Lihat detail**, lalu **Buka verifikasi**.
2. Pilih **Layak**, klik **Finalkan hasil**, lalu setujui konfirmasi. Klik **Buka tindak lanjut** dan tunjukkan bahwa status masih **Diajukan**.
3. Periksa **Status tujuan** berisi **Diverifikasi · Konfirmasi verifikasi**. Isi **Catatan petugas (opsional)** lalu klik **Simpan draf**. Kembali melalui menu **Tindak lanjut** dan buka kembali nomor pengajuan bertanda **Draf tersimpan**.
4. Klik **Ubah draf**, perbaiki catatan, lalu **Simpan perubahan**. Tunjukkan bahwa status, riwayat warga, dan jumlah notifikasi tetap. **Hapus draf** meminta konfirmasi dan hanya menghapus draf aktif.
5. Pada ringkasan klik **Terapkan perubahan** dan setujui dialog. Perlihatkan status **Diverifikasi** dan satu baris riwayat. Masuk sebagai pengusul di sesi terpisah, buka **Riwayat pengajuan** dan **Kotak Masuk**. Catatan petugas tetap privat.
6. Ulangi simpan dan terapkan dengan tujuan **Diproses** lalu **Selesai**. Pada pengajuan lain dengan hasil final **Tidak layak**, simpan draf tanpa alasan lalu coba terapkan. Klik **Ubah draf**, isi alasan, simpan dan terapkan lagi. Tunjukkan alasan pada tanda terima pengusul.

Setiap pengajuan memiliki paling banyak satu draf aktif. Petugas yang sedang ditugaskan dan berizin dapat mengelolanya. Versi draf mencegah halaman lama menimpa revisi terbaru. Penerapan mengunci draf dan menghubungkannya dengan satu ID riwayat. Pengiriman ulang versi yang sudah diterapkan tidak membuat riwayat atau notifikasi kedua.

## Koordinasi integrasi

- **Yusuf · PBI-14** — `FinalVerification` membaca `verification_results` berdasarkan `pengajuan_id` dan `is_final = true`. Hasil `layak` mendukung kelanjutan dan `tidak_layak` mendukung penolakan. Hasil kosong, draf, atau nilai lain mengunci tindakan.
- **Fajri · PBI-24** — Kode izin tindak lanjut adalah `tindak-lanjut.manage`. Setelah izin terdaftar melalui migration, Admin dapat memberikannya ke profil lewat pengelolaan hak akses. Aplikasi juga memeriksa penugasan dari `inspection_assignments`.
- **SCRUM-23 · PBI-18** — Listener dapat memakai `PengajuanStatusChanged` setelah transaksi berhasil commit. Event membawa ID pengajuan, ID riwayat, status sebelumnya dan status baru. ID riwayat bisa dipakai untuk mengenali notifikasi perubahan yang sama.

**Catatan TC-15-04.** Judul dan langkah pada PDF menguji hapus notifikasi. Kolom hasil yang diharapkan meminta pemeriksaan hapus draf. Satu tes menjalankan keduanya agar bukti mencakup kedua bagian tabel.

## TC-15-01 · Buat draf tindak lanjut

**Tujuan** — Menyimpan draf untuk ditinjau tanpa mengubah status.

**Akun dan data awal** — Petugas T berizin dan ditugaskan pada tiket A berstatus **Diverifikasi** dengan hasil final **Layak**.

1. Masuk sebagai T dan buka **Tindak lanjut pengajuan** A. Periksa status **Diverifikasi**.
2. Pada **Status tujuan** pilih **Diproses · Mulai tindak lanjut**, isi `Survei dijadwalkan`, lalu klik **Simpan draf**.
3. Muat ulang detail dan periksa ringkasan serta riwayat.

**Hasil yang diharapkan** — Draf muncul kembali dengan tujuan dan catatan yang sesuai. Status tetap **Diverifikasi**, riwayat tidak bertambah, dan notifikasi tetap kosong.

`php artisan dusk --filter=test_tc_15_01_buat_draf_tindak_lanjut`

## TC-15-02 · Baca draf dan riwayat

**Tujuan** — Meninjau draf aktif dan memastikan warga hanya melihat riwayat yang sudah tersimpan.

**Akun dan data awal** — Petugas T berizin dan ditugaskan pada tiket A milik warga A. Dua entri awal berakhir di **Diverifikasi**. Draf D mengarah ke **Diproses** dengan catatan `Catatan survei internal`.

1. Masuk sebagai T, buka **Daftar tindak lanjut** dan pilih tiket **PLTS-UJI-1** yang bertanda **Draf tersimpan**.
2. Periksa status saat ini, tujuan dan catatan di **Tinjau draf tindak lanjut**. Bandingkan dengan **Riwayat tindak lanjut**.
3. Masuk sebagai warga A dan buka detail tiket yang sama di **Riwayat pengajuan**.

**Hasil yang diharapkan** — Petugas melihat catatan dan tujuan dalam ringkasan yang terpisah. Warga melihat dua status yang sudah tercatat, sementara catatan dan tujuan draf tidak tampil.

`php artisan dusk --filter=test_tc_15_02_baca_draf_dan_riwayat`

## TC-15-03 · Ubah draf tindak lanjut

**Tujuan** — Memastikan penyuntingan memperbarui draf yang sama.

**Akun dan data awal** — Petugas T berizin dan ditugaskan. Tiket A **Diverifikasi** dengan hasil final **Layak** dan draf aktif berisi `Jadwal awal`.

1. Buka detail A, klik **Ubah draf**, ganti catatan menjadi `Survei dijadwalkan ulang`.
2. Klik **Simpan perubahan** dan muat ulang halaman ringkasan.
3. Periksa status dan riwayat, lalu buka **Kotak Masuk** sebagai warga A.

**Hasil yang diharapkan** — Catatan berubah pada ID draf yang sama. Status **Diverifikasi** dan jumlah riwayat tetap. Kotak masuk kosong.

`php artisan dusk --filter=test_tc_15_03_ubah_draf_tindak_lanjut`

## TC-15-04 · Hapus notifikasi dengan konfirmasi

**Tujuan** — Memeriksa pembatalan dan konfirmasi penghapusan.

**Akun dan data awal** — Warga A punya notifikasi N1 untuk riwayat R1 di tiket A. Petugas T berizin dan ditugaskan pada A. Untuk bagian pemeriksaan draf, T menyiapkan satu draf aktif.

1. Sebagai warga A, buka N1 di **Kotak Masuk**, klik **Hapus** lalu batalkan dialog. Periksa N1 masih ada.
2. Buka N1 lagi, klik **Hapus** dan konfirmasi. Uji tautan lama dan buka detail tiket A melalui riwayat.
3. Sebagai T, klik **Simpan draf** pada tiket A. Klik **Hapus draf**, batalkan, lalu muat ulang daftar.
4. Buka draf lagi, klik **Hapus draf**, konfirmasi dan muat ulang daftar.

**Hasil yang diharapkan** — N1 baru hilang sesudah konfirmasi dan tautan lamanya ditolak. Draf bertahan sesudah pembatalan, lalu hilang sesudah konfirmasi. Status tiket dan riwayat R1 tetap.

`php artisan dusk --filter=test_tc_15_04_hapus_notifikasi_dengan_konfirmasi`

## TC-15-05 · Terapkan transisi sah

**Tujuan** — Memastikan penerapan yang sah memperbarui status dan audit.

**Akun dan data awal** — Tiket A milik warga A berstatus **Diverifikasi**, berasal dari satu entri riwayat awal. Draf menuju **Diproses** dengan catatan `Survei dijadwalkan`. Petugas T berizin dan ditugaskan.

1. Buka **Tinjau draf tindak lanjut** sebagai T. Cocokkan nomor tiket, status asal, tujuan, dan catatan.
2. Klik **Terapkan perubahan** dan setujui dialog. Periksa status serta riwayat.
3. Masuk sebagai warga A dan buka detail pengajuan yang sama.

**Hasil yang diharapkan** — Draf ditandai telah diterapkan, status menjadi `diproses` dan riwayat bertambah satu dengan identitas petugas, status asal, tujuan, dan waktu. Warga melihat **Dalam Proses**.

`php artisan dusk --filter=test_tc_15_05_terapkan_transisi_sah`

## TC-15-06 · Tolak transisi yang melompati tahap

**Tujuan** — Memastikan server menolak perpindahan langsung dari Diajukan ke Selesai.

**Akun dan data awal** — Petugas T berizin dan ditugaskan pada tiket C berstatus **Diajukan** dengan hasil final **Layak**.

1. Buka formulir tindak lanjut tiket C dan periksa opsi tujuan.
2. Tes mengirim nilai `selesai` langsung lewat sesi T.
3. Muat ulang detail, lalu periksa status, riwayat, draf, dan notifikasi.

**Hasil yang diharapkan** — **Selesai** tidak ditawarkan. Server mengembalikan 422 dengan pesan bahwa tindakan tidak sesuai. Status tetap **Diajukan**, jumlah riwayat dan notifikasi tetap.

`php artisan dusk --filter=test_tc_15_06_tolak_transisi_yang_melompati_tahap`

## TC-15-07 · Validasi alasan dan hasil final

**Tujuan** — Memastikan alasan penolakan dan hasil final diperiksa ketika draf diterapkan.

**Akun dan data awal** — T berizin dan ditugaskan pada dua tiket. A **Diperiksa**, hasil final **Tidak layak**. B **Diajukan** dengan hasil **Layak** yang akan ditandai belum final sebelum penerapan.

1. Buka A, biarkan alasan kosong, klik **Simpan draf** lalu **Terapkan perubahan** dan konfirmasi.
2. Buka B dan klik **Simpan draf**. Tes menandai hasil verifikasi B belum final. Klik **Terapkan perubahan** dan konfirmasi dari halaman yang masih terbuka.
3. Periksa status kedua tiket dan jumlah riwayat serta notifikasi.

**Hasil yang diharapkan** — A menampilkan pesan alasan penolakan wajib. B menampilkan pesan hasil verifikasi final belum tersedia. Status, riwayat, dan notifikasi keduanya tetap.

`php artisan dusk --filter=test_tc_15_07_validasi_alasan_dan_hasil_final`

## TC-15-08 · Tolak draf basi

**Tujuan** — Mencegah penerapan draf yang menggunakan status asal lama.

**Akun dan data awal** — T berizin dan ditugaskan pada A berstatus **Diverifikasi** dengan hasil final **Layak**. Draf D menuju **Diproses**.

1. Buka detail dan simpan draf D. Tes menyimulasikan perubahan sah A ke **Diproses** beserta riwayatnya.
2. Muat ulang ringkasan D. Periksa peringatan draf lama. Tes juga mengirim penerapan D langsung.
3. Periksa status, riwayat, dan notifikasi.

**Hasil yang diharapkan** — UI mengunci penerapan. Server mengembalikan 422 dan meminta peninjauan ulang. Status **Diproses** dan satu riwayat dari aksi pertama tetap. Draf D belum diterapkan.

`php artisan dusk --filter=test_tc_15_08_tolak_draf_basi`

## TC-15-09 · Kirim ulang penerapan yang sama

**Tujuan** — Memeriksa bahwa pengiriman ulang atas draf yang sama hanya menghasilkan satu perubahan.

**Akun dan data awal** — T berizin dan ditugaskan pada A **Diajukan**, hasil final **Layak**. Draf valid menuju **Diverifikasi**.

1. Buka detail A dan simpan draf. Tes mengirim permintaan terapkan pertama.
2. Tes mengirim ulang permintaan yang sama dengan ID dan versi draf yang sama.
3. Muat ulang layar, lalu periksa penanda penerapan, jumlah riwayat, dan ID riwayat pada notifikasi.

**Hasil yang diharapkan** — Status menjadi **Diverifikasi**. Ada satu draf diterapkan, satu riwayat, dan satu notifikasi untuk ID riwayat itu.

`php artisan dusk --filter=test_tc_15_09_kirim_ulang_penerapan_yang_sama`

## TC-15-10 · Rollback jika riwayat gagal ditulis

**Tujuan** — Memastikan status dan draf tetap utuh saat penulisan riwayat gagal.

**Akun dan data awal** — T berizin dan ditugaskan pada A **Diajukan** dengan hasil final **Layak** dan draf D yang sah. Database uji SQLite sementara.

1. Buka detail A, simpan draf dan catat keadaan awal.
2. Tes memasang pemicu SQLite yang menolak penyimpanan riwayat. Klik **Terapkan perubahan** dan konfirmasi.
3. Periksa pesan gagal, status, riwayat, draf, dan notifikasi.

**Hasil yang diharapkan** — Petugas melihat pesan kegagalan dan draf tetap tersedia. Status **Diajukan**. Draf masih utuh. Riwayat serta notifikasi tidak bertambah.

`php artisan dusk --filter=test_tc_15_10_rollback_jika_riwayat_gagal_ditulis`

## TC-15-11 · Tolak akses langsung tanpa izin

**Tujuan** — Memastikan akses langsung ke detail dan penerapan diperiksa oleh server.

**Akun dan data awal** — T adalah petugas berizin dan ditugaskan pada A. G adalah akun Pemerintah tanpa izin. Warga A pemilik tiket. Satu sesi anonim.

1. Sebagai T, buka detail, simpan draf, dan periksa bahwa **Terapkan perubahan** tersedia.
2. Sebagai G dan warga A, buka alamat detail petugas, lalu tes mengirim permintaan terapkan langsung.
3. Keluar, buka lagi alamat detail sebagai anonim, lalu tes mengirim aksi yang sama. Periksa data setelah setiap percobaan.

**Hasil yang diharapkan** — G dan warga A mendapat 403. Anonim diarahkan ke login dan aksi JSON mendapat 401. Status, draf, dan riwayat tetap.

`php artisan dusk --filter=test_tc_15_11_tolak_akses_langsung_tanpa_izin`

## TC-15-12 · Lindungi tindak lanjut yang sudah diterapkan

**Tujuan** — Memastikan tindakan yang sudah diterapkan tetap terkunci.

**Akun dan data awal** — T berizin dan ditugaskan. Draf D sudah diterapkan pada A dengan catatan `Catatan penerapan` dan satu entri audit.

1. Buka detail sebagai T dan periksa status serta catatan di riwayat. Pastikan **Ubah draf** dan **Hapus draf** tidak tersedia untuk D.
2. Tes mengirim permintaan ubah dan hapus dengan ID draf D.
3. Periksa kembali data penerapan dan entri riwayat.

**Hasil yang diharapkan** — Kedua aksi mendapat 422. Status, catatan tindakan serta entri audit tetap sama.

`php artisan dusk --filter=test_tc_15_12_lindungi_tindak_lanjut_yang_sudah_diterapkan`

## Hasil pengujian aktual

Seluruh filter di atas dijalankan satu per satu dengan Chrome terlihat dan data SQLite sementara. **12 lulus dengan 179 pemeriksaan.**

| ID | Hasil | Jumlah pemeriksaan |
|---|---|---:|
| TC-15-01 | Lulus | 11 |
| TC-15-02 | Lulus | 20 |
| TC-15-03 | Lulus | 12 |
| TC-15-04 | Lulus | 15 |
| TC-15-05 | Lulus | 19 |
| TC-15-06 | Lulus | 12 |
| TC-15-07 | Lulus | 12 |
| TC-15-08 | Lulus | 11 |
| TC-15-09 | Lulus | 13 |
| TC-15-10 | Lulus | 13 |
| TC-15-11 | Lulus | 22 |
| TC-15-12 | Lulus | 19 |
