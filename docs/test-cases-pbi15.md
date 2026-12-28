# SCRUM-20 · PBI-15 · Tindak lanjut pengajuan

Setiap skenario ada di satu file di [tests/Browser/PBI15](../tests/Browser/PBI15). Contohnya, TC-15-01 ada di `TC1501Test.php`, sedangkan dua skenario kewenangan ada di `TC1505ATest.php` dan `TC1505BTest.php`. Jalankan perintah berfilter di bawah masing-masing skenario dari root proyek. Tiap filter membuat akun dan pengajuannya sendiri di SQLite sementara. TC-15-01 memfinalkan hasil melalui halaman PBI-14. Skenario lain menyiapkan kondisi awal langsung pada skema yang sama. Semua skenario memakai pembaca hasil final aplikasi.

| Status awal | Hasil verifikasi yang diperlukan | Tindakan petugas | Status akhir | Alasan wajib atau opsional |
|---|---|---|---|---|
| `diajukan` atau `diperiksa` | Final, mendukung kelanjutan | Konfirmasi verifikasi | `diverifikasi` | Opsional, tanpa isian |
| `diajukan` atau `diperiksa` | Final, mendukung penolakan | Tolak pengajuan | `ditolak` | Wajib |
| `diverifikasi` | Final, mendukung kelanjutan | Mulai tindak lanjut | `diproses` | Opsional, tanpa isian |
| `diproses` | Final, mendukung kelanjutan | Selesaikan tindak lanjut | `selesai` | Opsional, tanpa isian |

Hasil kosong atau draf mengunci tindakan. `ditolak` dan `selesai` mengakhiri alur.

## Demo sprint review

1. Gunakan tiket uji yang ditugaskan kepada petugas berizin verifikasi dan tindak lanjut. Buka **Antrean pemeriksaan**, **Lihat detail**, lalu **Buka verifikasi**.
2. Pilih **Layak**, klik **Finalkan hasil**, lalu setujui konfirmasi. Klik **Buka tindak lanjut** dan tunjukkan bahwa status masih **Diajukan**. Klik **Konfirmasi verifikasi** dan muat ulang untuk memperlihatkan status serta riwayatnya.
3. Buka **Daftar tindak lanjut** melalui menu **Tindak lanjut**. Lanjutkan tiket dengan **Mulai tindak lanjut** dan **Selesaikan tindak lanjut**.
4. Pada tiket dengan hasil final yang mendukung penolakan, klik **Tolak pengajuan** dengan alasan kosong untuk melihat pesan validasi. Isi alasan dan simpan. Buka tanda terima sebagai pengusul dan tunjukkan alasannya.

Setelah verifikasi final, tiket keluar dari antrean pemeriksaan. Petugas yang ditugaskan dapat membukanya kembali dari **Tindak lanjut**. Tombol tindakan saat ini langsung mengubah status. Tahap draf tindak lanjut yang diminta Jira belum tersedia.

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
4. Klik **Konfirmasi verifikasi**. Tunggu pesan berhasil lalu muat ulang halaman.
5. Periksa status **Diverifikasi**, tepat satu entri **Diajukan → Diverifikasi** dan satu notifikasi.
6. Klik **Kembali ke daftar tindak lanjut**, buka **PLTS-UJI-1**, lalu klik **Mulai tindak lanjut**.
7. Periksa status **Diproses**, klik **Selesaikan tindak lanjut**, lalu periksa **Selesai** dan hilangnya formulir.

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
2. Kosongkan **Alasan penolakan (dapat dilihat pengusul)** dan klik **Tolak pengajuan**.
3. Periksa pesan **Isi alasan penolakan sebelum menyimpan.** dan status **Diperiksa**.

**Hasil yang diharapkan** — Status tetap `diperiksa` dan riwayat tidak bertambah.

`php artisan dusk --filter=test_tc_15_04_rejection_requires_reason`

## TC-15-05A · Ditugaskan tanpa izin tindak lanjut

**Tujuan** — Memastikan izin antrean dan penugasan saja tidak cukup.

**Akun dan data awal** — Pemerintah aktif dengan izin antrean, tanpa izin tindak lanjut, ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka langsung alamat **Tindak lanjut pengajuan** untuk tiket tersebut. Periksa formulir tidak tampil. Tes juga memeriksa pesan profil tidak memberi izin pada respons server.
2. Buka **Antrean pemeriksaan**. Tes mengirim permintaan **Konfirmasi verifikasi** langsung dengan status awal `diajukan` karena tombol tindak lanjut tidak tersedia.

**Hasil yang diharapkan** — Halaman dan penyimpanan ditolak. Permintaan simpan mendapat 403, status tetap `diajukan`, dan tidak ada riwayat baru.

`php artisan dusk --filter=test_tc_15_05a_assigned_staff_without_permission_is_denied`

## TC-15-05B · Berizin tanpa penugasan

**Tujuan** — Memastikan izin tindak lanjut saja tidak memberi kewenangan atas tiket.

**Akun dan data awal** — Pemerintah aktif berizin antrean dan tindak lanjut, belum ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka langsung alamat **Tindak lanjut pengajuan** untuk tiket tersebut. Periksa formulir tidak tampil. Tes juga memeriksa pesan tiket tidak ditugaskan kepada akun ini pada respons server.
2. Buka **Antrean pemeriksaan**. Tes mengirim permintaan **Konfirmasi verifikasi** langsung dengan status awal `diajukan`.

**Hasil yang diharapkan** — Halaman dan penyimpanan ditolak. Permintaan simpan mendapat 403, status tetap `diajukan`, dan tidak ada riwayat baru.

`php artisan dusk --filter=test_tc_15_05b_permitted_staff_without_assignment_is_denied`

## TC-15-06 · Dua kiriman identik

**Tujuan** — Memastikan dua kiriman tindakan menghasilkan satu perubahan status dan satu entri.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka **Tindak lanjut pengajuan**.
2. Tes meniru dua kiriman tombol **Konfirmasi verifikasi** dengan status awal `diajukan`, tanpa isian alasan.
3. Muat ulang halaman dan periksa status **Diverifikasi** serta jumlah entri.

**Hasil yang diharapkan** — Satu kiriman berhasil, kiriman lain mendapat 422, dan tepat satu entri tersimpan.

`php artisan dusk --filter=test_tc_15_06_duplicate_submission_creates_one_history_entry`

## TC-15-07 · Formulir tertinggal dari status terbaru

**Tujuan** — Memastikan tindakan dari halaman lama tidak menimpa perubahan yang sudah disimpan.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada tiket `diajukan` dengan hasil final yang mendukung kelanjutan.

1. Buka **Tindak lanjut pengajuan** dan biarkan halaman terbuka.
2. Dari sesi browser yang sama, tes mengirim **Konfirmasi verifikasi** dan **Mulai tindak lanjut** lewat permintaan terpisah, tanpa memuat ulang halaman lama.
3. Klik **Konfirmasi verifikasi** pada halaman lama.
4. Periksa pesan **Status pengajuan sudah berubah.** dan status **Diproses**.

**Hasil yang diharapkan** — Status `diproses` dan dua entri yang lebih dulu disimpan tetap utuh.

`php artisan dusk --filter=test_tc_15_07_stale_form_preserves_new_status`

## TC-15-08 · Hasil final terikat pada satu pengajuan

**Tujuan** — Memastikan hasil final A tidak membuka tindakan pada B.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan pada A dan B, keduanya `diajukan`. A memiliki hasil final yang mendukung kelanjutan. B belum memiliki hasil.

1. Buka **Tindak lanjut pengajuan** A. Periksa tombol **Konfirmasi verifikasi** tersedia tanpa mengekliknya.
2. Buka halaman yang sama untuk B. Periksa pesan hasil final belum tersedia dan ketiadaan formulir.
3. Tes mencoba **Konfirmasi verifikasi** langsung untuk B dengan status awal `diajukan`.

**Hasil yang diharapkan** — B mendapat 422. A dan B tetap `diajukan` tanpa entri baru.

`php artisan dusk --filter=test_tc_15_08_final_result_does_not_unlock_another_submission`

## TC-15-09 · Alasan penolakan pada tanda terima

**Tujuan** — Membuktikan pengusul melihat alasannya dan warga lain tidak bisa membuka tanda terimanya.

**Akun dan data awal** — Pemerintah aktif berizin dan ditugaskan, satu akun pengusul, dan satu warga lain. Pengajuan berstatus `diperiksa` dengan hasil final yang mendukung penolakan.

1. Sebagai petugas, buka **Tindak lanjut pengajuan**. Isi **Alasan penolakan (dapat dilihat pengusul)** dengan “Lokasi yang diajukan berada di luar wilayah pelayanan.”
2. Klik **Tolak pengajuan**. Periksa status **Ditolak** dan ketiadaan formulir.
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
4. Tekan **Lihat detail**. Cocokkan nomor pengajuan, status **Diajukan**, dan ketersediaan tombol **Konfirmasi verifikasi**. Biarkan tombol itu tanpa diklik.
5. Pastikan kedua halaman muat dalam lebar layar. Periksa bahwa tidak ada perubahan status atau riwayat.

**Hasil yang diharapkan** — Petugas hanya melihat penugasannya sendiri. Tombol membuka detail yang sesuai dan kedua halaman tidak melebar melampaui layar.

`php artisan dusk --filter=test_tc_15_10_mobile_list_opens_assigned_ticket_without_overflow`
