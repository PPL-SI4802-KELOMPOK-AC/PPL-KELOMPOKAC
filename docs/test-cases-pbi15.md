# SCRUM-20 · PBI-15 · Tindak lanjut pengajuan

Setiap skenario ada di satu file di [tests/Browser/PBI15](../tests/Browser/PBI15). Contohnya, TC-15-01 ada di `TC1501Test.php`, sedangkan dua skenario kewenangan ada di `TC1505ATest.php` dan `TC1505BTest.php`. Jalankan perintah berfilter di bawah masing-masing skenario dari root proyek. Tiap filter membuat akun dan pengajuannya sendiri di SQLite sementara. TC-15-01 memfinalkan hasil melalui halaman PBI-14. Skenario lain menyiapkan kondisi awal langsung pada skema yang sama. Semua skenario memakai pembaca hasil final aplikasi.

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
php artisan dusk --filter=test_tc_15_11_draft_can_be_reviewed_edited_and_deleted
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

## TC-15-01 · Hasil final mendukung kelanjutan

**Tujuan** — Membuktikan perubahan status dan satu riwayat bertahan setelah muat ulang, serta menguji kelanjutan sampai selesai.

**Akun dan data awal** — Petugas Pemerintah aktif berizin antrean, verifikasi dan tindak lanjut. Petugas ditugaskan pada PLTS-UJI-1 berstatus `diajukan` tanpa hasil verifikasi.

1. Buka **Antrean pemeriksaan**, klik **Lihat detail**, lalu **Buka verifikasi**.
2. Pilih **Layak**, klik **Finalkan hasil**, lalu setujui dialog konfirmasi.
3. Klik **Buka tindak lanjut**. Periksa hasil **Layak**, status **Diajukan**, dan jumlah notifikasi yang masih nol.
4. Periksa tujuan **Diverifikasi · Konfirmasi verifikasi**. Klik **Simpan draf**, tinjau, klik **Terapkan perubahan** dan konfirmasi. Tunggu pesan berhasil lalu muat ulang halaman.
5. Periksa status **Diverifikasi**, tepat satu entri **Diajukan → Diverifikasi** dan satu notifikasi.
6. Klik **Kembali ke daftar tindak lanjut**, buka **PLTS-UJI-1**, lalu periksa tujuan **Diproses · Mulai tindak lanjut**. Klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi.
7. Periksa status **Diproses**, periksa tujuan **Selesai · Selesaikan tindak lanjut**. Klik **Simpan draf**, **Terapkan perubahan**, konfirmasi dan periksa **Selesai** dan hilangnya formulir.

**Hasil yang diharapkan** — Finalisasi mencatat satu entri hasil verifikasi tanpa mengubah status. Tiga perubahan berikutnya tercatat sebagai tindak lanjut. Entri tindak lanjut pertama memuat pengajuan, status awal, status baru, petugas dan waktu.

`php artisan dusk --filter=test_tc_15_01_final_verification_allows_follow_up`

## TC-15-02 · Hasil verifikasi belum ada

**Tujuan** — Memastikan tiket tanpa hasil verifikasi terkunci.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` tanpa hasil.

1. Buka **Tindak lanjut pengajuan** untuk tiket itu.
2. Periksa pesan hasil final belum tersedia, status **Diajukan**, dan ketiadaan formulir. Tidak ada tombol untuk diklik atau data yang perlu diisi.
3. Tes mengirim permintaan **Konfirmasi verifikasi** langsung dengan status awal `diajukan` melalui sesi browser yang sama.

**Hasil yang diharapkan** — Respons 422, status tetap `diajukan`, dan tidak ada entri baru.

`php artisan dusk --filter=test_tc_15_02_missing_verification_blocks_follow_up`

## TC-15-03 · Hasil verifikasi masih draf

**Tujuan** — Memastikan draf hasil yang mendukung kelanjutan belum bisa dipakai untuk menyimpan tindakan.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` dengan hasil draf.

1. Buka **Tindak lanjut pengajuan**.
2. Periksa pesan hasil final belum tersedia dan ketiadaan formulir. Tidak ada tombol untuk diklik atau data yang perlu diisi.
3. Tes mengirim permintaan **Konfirmasi verifikasi** langsung dengan status awal `diajukan`.

**Hasil yang diharapkan** — Respons 422, status tetap `diajukan`, dan tidak ada entri baru.

`php artisan dusk --filter=test_tc_15_03_draft_verification_blocks_follow_up`

## TC-15-04 · Alasan penolakan kosong

**Tujuan** — Memastikan penolakan mewajibkan alasan.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diperiksa` dengan hasil final yang mendukung penolakan.

1. Buka **Tindak lanjut pengajuan**.
2. Kosongkan **Alasan penolakan (dapat dilihat pengusul)** dan klik **Simpan draf**. Klik **Terapkan perubahan** lalu setujui konfirmasi.
3. Periksa pesan **Isi alasan penolakan sebelum menerapkan draf.** dan status **Diperiksa**.

**Hasil yang diharapkan** — Status tetap `diperiksa` dan riwayat tidak bertambah.

`php artisan dusk --filter=test_tc_15_04_rejection_requires_reason`

## TC-15-05A · Ditugaskan tanpa izin tindak lanjut

**Tujuan** — Memastikan izin antrean dan penugasan saja tidak cukup.

**Akun dan data awal** — Pemerintah aktif dengan izin antrean, tanpa izin tindak lanjut, ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka langsung alamat **Tindak lanjut pengajuan** untuk tiket tersebut. Periksa formulir tidak tampil. Tes juga memeriksa pesan profil tidak memberi izin pada respons server.
2. Buka **Prioritas Wilayah** untuk memperoleh token formulir. Tes mengirim permintaan simpan draf **Konfirmasi verifikasi** langsung dengan status awal `diajukan` karena tombol tindak lanjut tidak tersedia.

**Hasil yang diharapkan** — Halaman dan penyimpanan ditolak. Permintaan simpan mendapat 403, status tetap `diajukan`, dan tidak ada riwayat baru.

`php artisan dusk --filter=test_tc_15_05a_assigned_staff_without_permission_is_denied`

## TC-15-05B · Berizin tanpa penugasan

**Tujuan** — Memastikan izin tindak lanjut saja tidak memberi kewenangan atas tiket.

**Akun dan data awal** — Pemerintah aktif berizin antrean dan tindak lanjut, belum ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka langsung alamat **Tindak lanjut pengajuan** untuk tiket tersebut. Periksa formulir tidak tampil. Tes juga memeriksa pesan tiket tidak ditugaskan kepada akun ini pada respons server.
2. Buka **Prioritas Wilayah** untuk memperoleh token formulir. Tes mengirim permintaan simpan draf **Konfirmasi verifikasi** langsung dengan status awal `diajukan`.

**Hasil yang diharapkan** — Halaman dan penyimpanan ditolak. Permintaan simpan mendapat 403, status tetap `diajukan`, dan tidak ada riwayat baru.

`php artisan dusk --filter=test_tc_15_05b_permitted_staff_without_assignment_is_denied`

## TC-15-06 · Dua kiriman identik

**Tujuan** — Memastikan dua kiriman tindakan menghasilkan satu perubahan status dan satu entri.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka **Tindak lanjut pengajuan**.
2. Klik **Simpan draf**. Tes mengirim dua permintaan **Terapkan perubahan** dengan ID dan versi draf yang sama.
3. Muat ulang halaman dan periksa status **Diverifikasi** serta jumlah entri.

**Hasil yang diharapkan** — Kedua permintaan berakhir dengan HTTP 200 setelah pengalihan. Hanya satu perubahan, satu entri riwayat dan satu notifikasi tersimpan.

`php artisan dusk --filter=test_tc_15_06_duplicate_submission_creates_one_history_entry`

## TC-15-07 · Formulir tertinggal dari status terbaru

**Tujuan** — Memastikan tindakan dari halaman lama tidak menimpa perubahan yang sudah disimpan.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka **Tindak lanjut pengajuan**, klik **Simpan draf** dan biarkan ringkasan terbuka.
2. Tes menyimpan transisi ke Diverifikasi lalu Diproses melalui model pengajuan tanpa memuat ulang halaman.
3. Klik **Terapkan perubahan** pada halaman lama dan konfirmasi.
4. Periksa pesan **Status pengajuan sudah berubah. Tinjau ulang draf.** dan status **Diproses**.

**Hasil yang diharapkan** — Status `diproses` dan dua entri yang lebih dulu disimpan tetap utuh.

`php artisan dusk --filter=test_tc_15_07_stale_form_preserves_new_status`

## TC-15-08 · Hasil final terikat pada satu pengajuan

**Tujuan** — Memastikan hasil final A tidak membuka tindakan pada B.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada A dan B, keduanya `diajukan`. A memiliki hasil final yang mendukung kelanjutan. B belum memiliki hasil.

1. Buka **Tindak lanjut pengajuan** A. Periksa tujuan **Diverifikasi** dan tombol **Simpan draf** tanpa mengekliknya.
2. Buka halaman yang sama untuk B. Periksa pesan hasil final belum tersedia dan ketiadaan formulir.
3. Tes mencoba **Konfirmasi verifikasi** langsung untuk B dengan status awal `diajukan`.

**Hasil yang diharapkan** — B mendapat 422. A dan B tetap `diajukan` tanpa entri baru.

`php artisan dusk --filter=test_tc_15_08_final_result_does_not_unlock_another_submission`

## TC-15-09 · Alasan penolakan pada tanda terima

**Tujuan** — Membuktikan pengusul melihat alasannya dan warga lain tidak bisa membuka tanda terimanya.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan, satu akun pengusul, dan satu warga lain. Pengajuan berstatus `diperiksa` dengan hasil final yang mendukung penolakan.

1. Sebagai petugas, buka **Tindak lanjut pengajuan**. Isi **Alasan penolakan (dapat dilihat pengusul)** dengan “Lokasi yang diajukan berada di luar wilayah pelayanan.”
2. Klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi. Periksa status **Ditolak** dan ketiadaan formulir.
3. Masuk sebagai pengusul dan buka tanda terima di `/pengajuan/lokasi/terkirim/{id}`. Periksa alasannya tampil.
4. Masuk sebagai warga lain dan buka alamat tanda terima yang sama.

**Hasil yang diharapkan** — Ada satu riwayat penolakan. Pengusul melihat alasan. Warga lain mendapat 404 dan alasannya tidak tampil.

`php artisan dusk --filter=test_tc_15_09_rejection_reason_is_visible_only_to_the_applicant_among_residents`

## TC-15-10 · Daftar dan detail pada layar ponsel

**Tujuan** — Memastikan petugas dapat membuka tiket yang ditugaskan melalui menu ponsel tanpa menggulir ke samping.

**Akun dan data awal** — Petugas Pemerintah aktif dengan izin antrean dan tindak lanjut. Petugas ditugaskan pada tiket PLTS-20261212-01ABCDEFGHJKMNPQRSTVWXYZ12 berstatus Diajukan dengan hasil final Layak. Tiket PLTS-UJI-2 memiliki hasil Tidak layak dan tidak ditugaskan kepada petugas tersebut.

1. Buka **Antrean pemeriksaan** pada layar 320 × 720 piksel.
2. Tekan **Menu**, lalu pilih **Tindak lanjut**.
3. Periksa nomor tiket panjang dan hasil **Layak** pada **Daftar tindak lanjut**. Pastikan tiket PLTS-UJI-2 dan hasilnya tidak terlihat.
4. Tekan **Lihat detail**. Cocokkan nomor pengajuan, status **Diajukan**, dan ketersediaan tombol **Simpan draf**. Biarkan tombol itu tanpa diklik.
5. Pastikan kedua halaman muat dalam lebar layar. Periksa bahwa tidak ada perubahan status atau riwayat.

**Hasil yang diharapkan** — Petugas hanya melihat penugasannya sendiri. Tombol membuka detail yang sesuai dan kedua halaman tidak melebar melampaui layar.

`php artisan dusk --filter=test_tc_15_10_mobile_list_opens_assigned_ticket_without_overflow`

## TC-15-11 · Kelola draf tanpa mengubah status

**Tujuan** — Memeriksa pembuatan, pembukaan ulang, perubahan, pembatalan dan penghapusan draf.

**Akun dan data awal** — Petugas Pemerintah berizin dan ditugaskan pada PLTS-UJI-1, Diajukan, final Layak. Belum ada riwayat maupun notifikasi.

1. Di **Tindak lanjut pengajuan**, isi **Catatan petugas (opsional)** dengan “Jadwal awal” dan klik **Simpan draf**.
2. Klik **Kembali ke daftar tindak lanjut**, periksa **Draf tersimpan**, lalu buka **PLTS-UJI-1**.
3. Klik **Ubah draf**, ganti isian menjadi “Jadwal revisi”, klik **Simpan perubahan**, lalu muat ulang.
4. Klik **Terapkan perubahan** lalu batalkan dialog. Klik **Hapus draf**, batalkan dan muat ulang.
5. Klik **Hapus draf** lagi, setujui dan muat ulang.

**Hasil yang diharapkan** — Revisi tetap ada setelah pembatalan. Setelah penghapusan dikonfirmasi, formulir baru muncul. Status tetap Diajukan, riwayat dan notifikasi tetap kosong.

`php artisan dusk --filter=test_tc_15_11_draft_can_be_reviewed_edited_and_deleted`

## TC-15-12 · Kunci tindakan yang sudah diterapkan

**Tujuan** — Menguji audit penerapan dan kerahasiaan catatan petugas.

**Akun dan data awal** — Petugas berizin dan ditugaskan, pengusul, tiket Diajukan dengan hasil final Layak.

1. Buka **Tindak lanjut pengajuan**, isi “Catatan privat uji” dan klik **Simpan draf**.
2. Klik **Terapkan perubahan**, konfirmasi dan periksa riwayat beserta petugas dan waktu penerapan pada data uji.
3. Tes mengirim PUT dan DELETE langsung terhadap draf yang sudah diterapkan.
4. Masuk sebagai pengusul dan periksa **Riwayat pengajuan** serta tanda terima.

**Hasil yang diharapkan** — Kedua permintaan ditolak 422. ID riwayat pada tindakan dan notifikasi sama. Catatan terlihat di riwayat petugas dan tersembunyi dari tanda terima.

`php artisan dusk --filter=test_tc_15_12_applied_draft_is_immutable_and_private`

## TC-15-13 · Draf lama, tiket lain dan perubahan hasil

**Tujuan** — Memastikan server memeriksa ulang versi, tiket dan verifikasi.

**Akun dan data awal** — Petugas berizin dan ditugaskan pada dua tiket berstatus Diajukan dengan hasil final Layak.

1. Pada detail tiket A klik **Simpan draf**, lalu **Ubah draf**, isi “Versi kedua” dan klik **Simpan perubahan**.
2. Tes mengirim penerapan versi pertama pada A, lalu ID draf A melalui alamat tiket B.
3. Tes membatalkan penanda final pada data uji A dan mencoba menerapkan versi terbaru. Muat ulang detail A.

**Hasil yang diharapkan** — Respons berturut-turut 422, 404, 422. Draf usang dapat dihapus. Kedua status tetap, riwayat dan notifikasi kosong.

`php artisan dusk --filter=test_tc_15_13_stale_revision_and_wrong_ticket_cannot_apply`

## TC-15-14 · Gagal menulis riwayat dan coba ulang

**Tujuan** — Membuktikan transaksi mengembalikan status dan draf jika penulisan riwayat gagal.

**Akun dan data awal** — Petugas berizin dan ditugaskan, tiket Diajukan dengan hasil final Layak, SQLite sementara.

1. Buka detail, klik **Simpan draf**.
2. Tes memasang pemicu SQLite yang menggagalkan INSERT riwayat. Klik **Terapkan perubahan** dan konfirmasi.
3. Periksa pesan **Perubahan gagal disimpan. Draf tetap tersedia.** beserta status, riwayat, penanda penerapan dan notifikasi.
4. Setelah pemicu dihapus, muat ulang, klik **Terapkan perubahan** lalu konfirmasi.

**Hasil yang diharapkan** — Percobaan pertama gagal, tiket tetap Diajukan, draf utuh, nol riwayat dan notifikasi. Percobaan kedua menghasilkan Diverifikasi dengan satu riwayat dan satu notifikasi.

`php artisan dusk --filter=test_tc_15_14_history_failure_preserves_draft_and_allows_retry`

## TC-15-15 · Kewenangan berubah saat draf terbuka

**Tujuan** — Menguji pencabutan penugasan dan izin di sisi server.

**Akun dan data awal** — Petugas berizin dan ditugaskan, tiket Diajukan dengan hasil final Layak.

1. Buka detail lalu klik **Simpan draf**.
2. Tes mencabut penugasan sementara dan mencoba menerapkan serta menghapus draf dari sesi lama.
3. Tes mengembalikan penugasan, mencabut izin tindak lanjut dan mencoba menerapkan serta mengubah draf.

**Hasil yang diharapkan** — Empat respons 403. Draf aktif versi pertama tetap utuh. Status tetap Diajukan, nol riwayat dan notifikasi.

`php artisan dusk --filter=test_tc_15_15_revoked_access_blocks_pending_draft`

## TC-15-16 · Tolak lompatan status dan pengajuan warga yang masih draf

**Tujuan** — Memeriksa validasi server saat pengguna melewati pilihan di layar.

**Akun dan data awal** — Petugas berizin dan ditugaskan pada A berstatus Diajukan dengan hasil final Layak dan B yang masih draf warga.

1. Buka **Tindak lanjut pengajuan** A. Pastikan tujuan **Diverifikasi** terpilih.
2. Tes mengirim permintaan simpan langsung dengan tujuan Selesai dan Ditolak, masing-masing dengan alasan “Uji transisi terlarang”.
3. Tes mengirim permintaan simpan untuk B lalu membuka detail B.

**Hasil yang diharapkan** — Kedua permintaan A mendapat 422. B mendapat 404 dan formulir tidak terlihat. Status tetap dan tidak ada draf tindak lanjut, riwayat, atau notifikasi baru.

`php artisan dusk --filter=test_tc_15_16_illegal_targets_and_unsubmitted_tickets_are_blocked`

## TC-15-17 · Akses sebelum migrasi

**Tujuan** — Memastikan petugas dapat membaca status saat tabel draf belum tersedia.

**Akun dan data awal** — Petugas berizin dan ditugaskan pada PLTS-UJI-1 berstatus Diajukan dengan hasil final Layak. Tes menyimulasikan skema lama hanya pada SQLite sementara.

1. Buka **Daftar tindak lanjut** dan periksa pesan bahwa daftar hanya bisa dibaca.
2. Klik **PLTS-UJI-1**, periksa status dan pesan penyimpanan draf belum tersedia.
3. Tes mencoba menyimpan draf langsung melalui sesi browser.

**Hasil yang diharapkan** — Tidak ada formulir. Permintaan simpan mendapat 503. Status tetap Diajukan tanpa riwayat atau notifikasi baru.

`php artisan dusk --filter=test_tc_15_17_pending_migration_keeps_follow_up_read_only`
