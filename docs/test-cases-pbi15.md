# SCRUM-20 · PBI-15 · Tindak lanjut pengajuan

Daftar ini mengikuti 12 ID dan judul pada bagian 7 PDF ekspor Jira SCRUM-20. Setiap skenario punya satu file `TC15xxTest.php` di [tests/Browser/PBI15](../tests/Browser/PBI15). Semua filter di panduan ini memakai `terangdesa_uji_tim` di TiDB. Jalankan filter dari folder proyek.

| Status awal | Hasil verifikasi yang diperlukan | Tindakan petugas | Status akhir | Alasan wajib atau opsional |
|---|---|---|---|---|
| `diajukan` atau `diperiksa` | Final, mendukung kelanjutan | Konfirmasi verifikasi | `diverifikasi` | Catatan petugas opsional |
| `diajukan` atau `diperiksa` | Final, mendukung penolakan | Tolak pengajuan | `ditolak` | Wajib |
| `diverifikasi` | Final, mendukung kelanjutan | Mulai tindak lanjut | `diproses` | Catatan petugas opsional |
| `diproses` | Final, mendukung kelanjutan | Selesaikan tindak lanjut | `selesai` | Catatan petugas opsional |

Hasil kosong atau draf mengunci tindakan. `ditolak` dan `selesai` mengakhiri alur.

## Menjalankan tes untuk demo

Perintah `php artisan dusk --filter=...` di setiap skenario membuka jendela Chrome. Terminal menampilkan langkah sebelum aksi dijalankan. Secara bawaan, aksi berikutnya menunggu 3 detik dan hasil terakhir terlihat selama 5 detik sebelum Chrome ditutup.

Untuk memberi waktu lebih panjang saat presentasi di PowerShell, atur jeda dalam milidetik lalu jalankan skenario yang ingin ditunjukkan.

```powershell
$env:DUSK_STEP_PAUSE = '5000'
$env:DUSK_RESULT_PAUSE = '8000'
php artisan dusk --filter=test_tc_15_03_ubah_draf_tindak_lanjut
```

Atur `DB_DUSK_DATABASE=terangdesa_uji_tim` di `.env`. Setiap filter membuka Chrome lewat server Laravel sementara. Aplikasi harian memakai `DB_DATABASE`. Tes membuat akun serta pengajuan baru untuk percobaan itu, mencetak ID di terminal, dan mempertahankan hasilnya di TiDB.

### Melihat hasil di SQL Editor

Pilih `terangdesa_uji_tim` dan cari nomor atau ID pengajuan dari terminal. Lihat status di `pengajuan_plts`, draf di `tindak_lanjut_pengajuan`, riwayat di `riwayat_status_pengajuan`, dan pesan warga di `notifikasi`. Untuk pengujian yang menghapus draf, baris draf memang hilang sesudah konfirmasi. Data lain dari percobaan tersebut tetap bisa dicek.

### Membuka kembali hasil Dusk di website

Setelah Dusk selesai, ID pengajuan dan ID akun tercetak di terminal. Web utama tetap menggunakan `DB_DATABASE=terangdesa`, sedangkan server review khusus memakai `terangdesa_uji_tim` pada port 8001. Pastikan `APP_ENV=local` serta `DB_DUSK_DATABASE=terangdesa_uji_tim` di .env dan jalankan `php artisan config:clear`.

Di terminal pertama jalankan:

```powershell
php artisan dusk:review-serve
```

Di terminal kedua, aktifkan mode review sekali per sesi PowerShell, lalu jalankan salah satu dari 25 TC PBI-15/18:

```powershell
$env:DUSK_REVIEW_CREDENTIALS = '1'
php artisan dusk --filter=TC1501Test
```

Setelah seluruh assertion skenario berhasil, terminal menampilkan ID data, email dan password acak akun sintetis yang dibuat pada percobaan tersebut, termasuk warga lain serta petugas tanpa izin jika ada. Login di http://127.0.0.1:8001/login dengan akun sesuai skenario, lalu buka tautan tindak lanjut, riwayat, atau Kotak Masuk yang tercetak. Tidak perlu reset password setiap TC. TC-18-10 juga menghasilkan akun meskipun tidak membuat pengajuan. Khusus TC-18-13, gunakan akun tetap dan password dari DUSK_TC1813_PASSWORD di .env; tes mencetak satu ID pengajuan baru per percobaan.

Mode ini hanya untuk lingkungan local/testing, tidak aktif tanpa opt-in atau saat CI terdeteksi. Password hanya disimpan sebagai hash di database dan plaintext sementara di memori/terminal; jangan bagikan rekaman terminal atau commit password. Matikan mode dengan `Remove-Item Env:DUSK_REVIEW_CREDENTIALS` jika selesai. Server review menggunakan cookie tersendiri; gunakan jendela privat terpisah untuk dua peran. Tekan Ctrl+C untuk menutup server review. Web utama tetap terpisah.

Jika ingin membuka hasil tes lama (atau password terlanjur hilang), reset akun sintetis menggunakan `php artisan dusk:review-account ID_PENGAJUAN --role=petugas`, `--role=warga`, atau `--user=ID_AKUN` jika tidak ada penugasan/pengajuan. Akun tetap TC-18-13 tidak memakai perintah reset ini. Perintah ini memerlukan konfirmasi; password lama tidak berlaku lagi.

Akses review tidak mengubah izin, penugasan, status maupun hasil tes. Data yang telah dihapus tidak muncul lagi; pada skenario penolakan akses, respons 403/404 memang diharapkan. Server review menampilkan kondisi akhir, bukan mengulang simulasi kegagalan sementara (misalnya TC-15-10).

## Demo sprint review

Jika tabel draf belum tersedia di database tujuan, jalankan migrasi ini satu kali setelah memastikan lingkungan yang dipilih. Database uji tim sudah memiliki tabel draf.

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

## TC-15-01 · Buat draf tindak lanjut

**Sebelum mulai** — Petugas yang ditugaskan punya pengajuan berstatus **Diverifikasi** dan hasil akhir **Layak**.

1. Buka **Tindak lanjut pengajuan** dan cek statusnya.
2. Pilih **Diproses**, isi `Survei dijadwalkan`, lalu klik **Simpan draf**.
3. Muat ulang halaman.

**Yang harus terlihat** — Draf dan catatannya masih ada. Status tetap **Diverifikasi**. Riwayat dan notifikasi tidak bertambah.

`php artisan dusk --filter=test_tc_15_01_buat_draf_tindak_lanjut`

## TC-15-02 · Baca draf dan riwayat

**Sebelum mulai** — Petugas punya pengajuan dengan dua catatan perubahan status. Ada draf menuju **Diproses** dengan catatan `Catatan survei internal`.

1. Masuk sebagai petugas dan pilih pengajuan **Draf tersimpan** dari daftar **Tindak lanjut**.
2. Cek catatan dan tujuan di ringkasan draf. Lihat juga riwayat di bawahnya.
3. Masuk sebagai warga pemilik dan buka pengajuan yang sama dari **Riwayat pengajuan**.

**Yang harus terlihat** — Petugas bisa melihat draf dan riwayat. Warga hanya melihat status yang sudah tersimpan, tanpa catatan atau tujuan draf.

`php artisan dusk --filter=test_tc_15_02_baca_draf_dan_riwayat`

## TC-15-03 · Ubah draf tindak lanjut

**Sebelum mulai** — Pengajuan **Diverifikasi** sudah punya draf dengan catatan `Jadwal awal`.

1. Klik **Ubah draf** dan ganti catatan menjadi `Survei dijadwalkan ulang`.
2. Klik **Simpan perubahan**, lalu muat ulang halaman.
3. Buka **Kotak Masuk** sebagai warga pemilik.

**Yang harus terlihat** — Catatan baru tersimpan di draf yang sama. Status dan riwayat tetap, kotak masuk masih kosong.

`php artisan dusk --filter=test_tc_15_03_ubah_draf_tindak_lanjut`

## TC-15-04 · Hapus draf tindak lanjut dengan konfirmasi

**Sebelum mulai** — Petugas berizin dan ditugaskan pada pengajuan **Diverifikasi** dengan hasil akhir **Layak**. Pengajuan sudah punya satu riwayat dan satu notifikasi. Tes menyimpan draf berisi `Survei dijadwalkan`.

1. Klik **Hapus draf**, lalu batalkan. Muat ulang halaman detail dan cek drafnya masih muncul.
2. Klik **Hapus draf** lagi dan kali ini setujui konfirmasi. Muat ulang halaman.
3. Cek status dan riwayat di detail pengajuan. Masuk sebagai warga pemilik dan cek **Kotak Masuk**.

**Yang harus terlihat** — Draf yang sama masih ada setelah dibatalkan. Setelah penghapusan dikonfirmasi, draf hilang dan tombol **Simpan draf** tersedia lagi. Status tetap **Diverifikasi**. Riwayat dan notifikasi yang sudah ada tetap tersimpan tanpa penambahan.

`php artisan dusk --filter=test_tc_15_04_hapus_draf_tindak_lanjut_dengan_konfirmasi`

## TC-15-05 · Terapkan transisi sah

**Sebelum mulai** — Tes membuat pengajuan uji baru di TiDB. Statusnya **Diverifikasi**, hasil akhirnya **Layak**, dan sudah ada satu catatan riwayat.

1. Masuk sebagai petugas, buka pengajuan, isi `Survei dijadwalkan`, lalu klik **Simpan draf**. Cek tujuan **Diproses** dan status masih **Diverifikasi**.
2. Klik **Terapkan perubahan** dan setujui konfirmasi.
3. Masuk sebagai warga pemilik lalu buka pengajuan yang sama dari **Riwayat pengajuan**.

**Yang harus terlihat** — Status menjadi **Diproses** dan warga melihat **Dalam Proses**. Di TiDB, draf ditandai sudah diterapkan. Tercatat satu riwayat baru berisi status lama, status baru, petugas, dan waktu. Satu notifikasi tersimpan untuk warga pemilik.

`php artisan dusk --filter=test_tc_15_05_terapkan_transisi_sah`

## TC-15-06 · Tolak transisi yang melompati tahap

**Sebelum mulai** — Pengajuan berstatus **Diajukan** dengan hasil akhir **Layak**.

1. Buka formulir **Tindak lanjut pengajuan** dan cek pilihan status.
2. Tes mencoba meminta status **Selesai** langsung ke aplikasi.
3. Muat ulang dan cek data pengajuan.

**Yang harus terlihat** — Pilihan **Selesai** tidak tampil dan permintaan ditolak. Pengajuan tetap **Diajukan**. Tidak ada draf, riwayat, atau notifikasi baru.

`php artisan dusk --filter=test_tc_15_06_tolak_transisi_yang_melompati_tahap`

## TC-15-07 · Validasi alasan dan hasil final

**Sebelum mulai** — Ada dua pengajuan uji. Pengajuan A punya hasil akhir **Tidak layak**. Pengajuan B awalnya punya hasil **Layak** yang sudah final.

1. Di pengajuan A, kosongkan alasan. Klik **Simpan draf**, lalu **Terapkan perubahan** dan konfirmasi.
2. Di pengajuan B, simpan draf. Tes mengubah hasil verifikasinya menjadi belum final. Dari halaman yang masih terbuka, klik **Terapkan perubahan** dan konfirmasi.
3. Periksa pesan dan status kedua pengajuan.

**Yang harus terlihat** — Pengajuan A menampilkan pesan bahwa alasan penolakan wajib diisi. Pengajuan B menampilkan pesan bahwa hasil akhir belum tersedia. Status keduanya tetap, tanpa riwayat atau notifikasi baru.

`php artisan dusk --filter=test_tc_15_07_validasi_alasan_dan_hasil_final`

## TC-15-08 · Tolak draf basi

**Sebelum mulai** — Pengajuan **Diverifikasi** punya draf menuju **Diproses**.

1. Setelah draf disimpan, tes membuat perubahan sah ke **Diproses** seolah pengajuan sudah ditangani dari halaman lain.
2. Muat ulang draf lama. Tes juga mencoba langsung menerapkannya.
3. Cek status, riwayat, dan notifikasi.

**Yang harus terlihat** — Aplikasi meminta petugas meninjau draf lama. Pengajuan tetap **Diproses**. Riwayat dan notifikasi hanya berasal dari perubahan pertama.

`php artisan dusk --filter=test_tc_15_08_tolak_draf_basi`

## TC-15-09 · Kirim ulang penerapan yang sama

**Sebelum mulai** — Pengajuan **Diajukan** punya draf menuju **Diverifikasi**.

1. Tes mengirim permintaan **Terapkan perubahan**.
2. Tes mengirim permintaan yang sama sekali lagi untuk draf itu.
3. Muat ulang halaman dan cek hasilnya.

**Yang harus terlihat** — Status **Diverifikasi**. Hanya ada satu draf diterapkan, satu riwayat, dan satu notifikasi yang menunjuk ke riwayat itu.

`php artisan dusk --filter=test_tc_15_09_kirim_ulang_penerapan_yang_sama`

## TC-15-10 · Rollback jika riwayat gagal ditulis

**Sebelum mulai** — Pengajuan **Diajukan** punya draf yang siap diterapkan.

1. Buka detail, simpan draf, dan ingat status awal pengajuan.
2. Tes sengaja membuat penyimpanan riwayat gagal. Klik **Terapkan perubahan** dan konfirmasi.
3. Cek pesan di layar dan data yang tersimpan.

**Yang harus terlihat** — Petugas melihat pesan gagal. Status tetap **Diajukan** dan draf masih ada. Riwayat dan notifikasi tidak bertambah.

`php artisan dusk --filter=test_tc_15_10_rollback_jika_riwayat_gagal_ditulis`

## TC-15-11 · Tolak akses langsung tanpa izin

**Sebelum mulai** — Ada petugas yang ditugaskan dan punya izin, petugas tanpa izin, warga pemilik pengajuan, dan sesi tanpa login.

1. Masuk sebagai petugas berizin, simpan draf, dan cek tombol **Terapkan perubahan** muncul.
2. Coba buka halaman petugas dan kirim aksi terapkan sebagai petugas tanpa izin, lalu sebagai warga.
3. Keluar dan ulangi percobaan tanpa login.

**Yang harus terlihat** — Petugas tanpa izin dan warga ditolak. Pengunjung tanpa login diarahkan ke halaman masuk. Status, draf, dan riwayat tidak berubah.

`php artisan dusk --filter=test_tc_15_11_tolak_akses_langsung_tanpa_izin`

## TC-15-12 · Lindungi tindak lanjut yang sudah diterapkan

**Sebelum mulai** — Petugas sudah menerapkan satu draf dengan catatan `Catatan penerapan`.

1. Buka detail dan cek catatannya di **Riwayat tindak lanjut**.
2. Periksa tombol **Ubah draf** dan **Hapus draf** untuk draf yang sudah diterapkan.
3. Tes mencoba mengubah dan menghapus draf tersebut langsung ke aplikasi.

**Yang harus terlihat** — Tombol ubah dan hapus tidak tersedia. Kedua permintaan ditolak. Isi draf yang sudah diterapkan dan riwayatnya tetap sama.

`php artisan dusk --filter=test_tc_15_12_lindungi_tindak_lanjut_yang_sudah_diterapkan`

## Hasil pengujian aktual

Semua filter di panduan ini lulus satu per satu dengan jendela Chrome terlihat dan hasil disimpan di `terangdesa_uji_tim`. Jeda dipersingkat khusus saat verifikasi. Tabel berikut mencatat percobaan yang lulus.

| ID | Hasil | Pemeriksaan | Bukti di TiDB |
|---|---|---:|---|
| TC-15-01 | Lulus | 10 | Pengajuan 150028 |
| TC-15-02 | Lulus | 19 | Pengajuan 150029 |
| TC-15-03 | Lulus | 11 | Pengajuan 150030 |
| TC-15-04 | Lulus | 24 | Pengajuan 150031 |
| TC-15-05 | Lulus | 24 | Pengajuan 150032 |
| TC-15-06 | Lulus | 11 | Pengajuan 150033 |
| TC-15-07 | Lulus | 11 | Pengajuan 150034, 150035 |
| TC-15-08 | Lulus | 10 | Pengajuan 150036 |
| TC-15-09 | Lulus | 12 | Pengajuan 150037 |
| TC-15-10 | Lulus | 12 | Pengajuan 150038 |
| TC-15-11 | Lulus | 21 | Pengajuan 150039 |
| TC-15-12 | Lulus | 18 | Pengajuan 150013 |
