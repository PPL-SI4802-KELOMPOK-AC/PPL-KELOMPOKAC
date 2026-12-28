# Refactoring Code Smell Explorer · 14 Desember 2026

Dua pemindaian lokal memakai aturan yang sama. Setiap folder dinilai terpisah dalam 45 scope. Versi awal memuat 421 berkas dan 416 kelas. Versi akhir memuat 459 berkas dan 454 kelas. Penambahan berkas berasal dari pemisahan tanggung jawab dan pemakaian ulang kode.

Total temuan turun dari **983 ke 777**. P2 awal terdiri dari 10 temuan aplikasi dan 75 temuan tes. Angka ini berasal dari data Explorer sebelum dan sesudah perubahan pada sesi yang sama. Laporan lama dengan pengelompokan berbeda tidak dipakai sebagai pembanding.

| Prioritas | Awal | Akhir | Perubahan |
|---|---:|---:|---:|
| P1 | 0 | 0 | +0 |
| P2 | 85 | 0 | -85 |
| P3 | 238 | 51 | -187 |
| P4 | 172 | 205 | +33 |
| P5 | 488 | 521 | +33 |

Penurunan jumlah temuan bersih tidak sama dengan banyaknya masalah yang terselesaikan. Perubahan struktur kelas dapat mengubah prioritas dan memunculkan temuan baru, termasuk kelas kecil dan fungsi pembantu. P4 dan P5 meningkat.

## Tahap kedua · P3 aplikasi

Dibandingkan dengan hasil setelah tahap P2, temuan P3 aplikasi turun dari 20 menjadi 5. Total temuan aplikasi turun dari 147 ke 141. Di seluruh proyek, P3 turun dari 153 ke 138, P4 naik dari 180 ke 186 dan P5 naik dari 504 ke 506. Total turun dari 837 ke 830. P1 dan P2 tetap nol.

| Bagian | Perubahan tahap P3 |
|---|---|
| Dashboard | GovernmentDashboard memakai DashboardRegions untuk kueri dan ringkasan wilayah serta DashboardNotes untuk catatan dan penjelasan periode. |
| Peta | MapClusters mengelompokkan titik. VerificationMapPoint memeriksa koordinat pengajuan dan lokasi desa cadangan. |
| Kandidat | PencarianWilayahKandidat menangani pencarian wilayah. KandidatPrioritas menyimpan riwayat perubahan dan Wilayah menyediakan indikator listrik serta koordinat desa. |
| Hak akses | StaffProfileManager menerima data penetapan dalam satu array. StaffAccessController dan pemanggil di PBI24TestCase mengikuti perubahan ini. ProfileChange menghitung perbedaan untuk StaffAccessAudit. |
| Pengajuan | LokasiPengajuanController menyiapkan nilai formulir secara terpisah. PengajuanController menentukan wilayah melalui submissionRegion. ProgresElektrifikasiController mengunci dan memeriksa pemilik draf di lockDraft. |
| Edukasi | KategoriEdukasi menormalkan nama dan memeriksa duplikasi. AdminKategoriEdukasiController tetap menangani kesalahan penyimpanan. |

Controller menjadi induk 24 kelas. Banyaknya turunan menjelaskan peringatan Shotgun Surgery. LocationRequest, SaveAdminUserRequest, SaveWilayahRequest dan StoreBuktiPengajuanRequest memiliki susunan array yang mirip, tetapi bidang, aturan, serta pesan validasinya berbeda. Keempatnya tetap terpisah agar perubahan pada satu formulir tidak memengaruhi formulir lain.

## Perubahan pada aplikasi

| Bagian | Perubahan |
|---|---|
| LoginController dan User | Pisahkan izin masuk, pembatalan penghapusan dengan penguncian baris, pemeriksaan URL lokal, izin tujuan dan rute cadangan. Tambahkan pengujian subjalur sah dan awalan URL yang mirip. |
| Middleware dan Form Request | RequireRole memusatkan penanganan tamu dan pengecekan peran. Pesan per peran dipertahankan. LocationRequest menyatukan normalisasi koma desimal, aturan koordinat dan pesan validasi yang sama. |
| Pengajuan | Pindahkan pembuatan draf, pengiriman, dan pencatatan tindak lanjut ke PengajuanPlts. Pisahkan pemilihan draf, penyimpanan foto, batas foto, dan pencatatan metadata. Kunci basis data dan pembersihan objek saat gagal tetap ada. |
| Riwayat, antrean, verifikasi | Pisahkan filter tanggal, pencarian desa, jumlah pengajuan, kueri antrean, pemilihan detail serta pencatatan hasil verifikasi. |
| Progres dan laporan | Pindahkan kelengkapan, finalisasi dan data awal koreksi ke ProgresElektrifikasi. Gunakan ringkasan Wilayah untuk daftar dan detail. Pisahkan perhitungan laporan per kabupaten, pengajuan, dan progres final. |
| Peta dan dashboard | MapRegion menyusun data publik wilayah. Geometry dan CachedGeometry memusatkan pemeriksaan koordinat. Pisahkan pemilihan wilayah, agregasi pengajuan, periode, catatan, detail poligon serta label tampilan tersimpan. areaDetail kini menerima data permintaan tervalidasi, filter, dan daftar kode wilayah. Pemanggil di GovernmentDashboardController telah disesuaikan. |
| Kandidat prioritas | Pisahkan penguncian pasangan kandidat dan pemeriksaan tetangga aktual. Gunakan sumber geometri desa yang sama dengan dashboard. |
| Artikel dan kategori | Pisahkan pengenalan galat foreign key dari proses simpan dan hapus. |
| Akses petugas dan perintah Artisan | Gunakan metadata izin per modul dan validasi bersama saat membuat akun. Pisahkan validasi konfigurasi, pengujian koneksi, verifikasi penulisan, pembersihan dan pembuatan data referensi peta. |

## Contoh perubahan per metode

SLOC menghitung baris kode sumber. CC mengukur kompleksitas siklomatik. Angka hanya mencakup metode yang disebutkan. Beberapa cabang kini berada di metode terpisah.

| Metode | SLOC awal → akhir | CC awal → akhir |
|---|---:|---:|
| LoginController::store() | 46 → 16 | 31 → 3 |
| BuktiPengajuanController::store() | 61 → 30 | 9 → 4 |
| InspectionQueueController::index() | 66 → 26 | 17 → 8 |
| RiwayatPengajuanController::index() | 77 → 27 | 15 → 2 |
| GovernmentDashboard::data() | 134 → 29 | 38 → 7 |
| MapData::buildSnapshot() | 87 → 51 | 30 → 14 |
| LaporanElektrifikasiService::preview() | 68 → 29 | 19 → 5 |
| KandidatPrioritasService::pindah() | 52 → 39 | 18 → 13 |
| CheckR2Connection::handle() | 64 → 34 | 33 → 8 |
| CheckTiDbConnection::handle() | 97 → 35 | 37 → 8 |
| FillVillageLocations::handle() | 74 → 40 | 25 → 12 |

## Tahap ketiga · P3 pengujian

Temuan P3 di tests turun dari 128 ke 83. Secara keseluruhan P3 turun dari 138 ke 93, P4 naik dari 186 ke 207 dan P5 naik dari 506 ke 524. Jumlah temuan turun dari 830 menjadi 824. Pemisahan fungsi dan kelas juga memunculkan temuan baru. P1 dan P2 tetap nol. Aturan analyzer tetap sama.

- PBI01, PBI02 dan PBI05 memisahkan data wilayah, interaksi peta dan pemeriksaan hasil pencarian.
- PBI06 sampai PBI10 memakai ulang persiapan lokasi, pengujian berkas yang ditolak dan pemeriksaan draf. Simulasi kegagalan penyimpanan dan pencatatan metadata tetap terpisah.
- PBI11 dan PBI12 memisahkan data uji, sesi browser dan pemeriksaan urutan riwayat. PBI13 dan PBI15 memisahkan bukti, penugasan dan izin.
- PBI16 dan PBI17 berbagi konfigurasi server edukasi. PBI19 dan PBI20 memisahkan tabel dashboard serta data kandidat.
- PBI21 dan PBI22 memisahkan data sementara dan urutan pembersihannya. PBI23 dan PBI24 memakai konfigurasi server bersama dengan nama database dan cookie terpisah.
- PengajuanHistoryTest memisahkan tabel pengajuan, lampiran dan riwayat. Rincian perubahan tiap berkas tersedia di CSV.

| Scope tes | P3 sebelum | P3 sesudah |
|---|---:|---:|
| tests | 0 | 0 |
| tests/Browser | 2 | 2 |
| tests/Browser/PBI01 | 3 | 1 |
| tests/Browser/PBI02 | 1 | 0 |
| tests/Browser/PBI03 | 1 | 1 |
| tests/Browser/PBI04 | 0 | 0 |
| tests/Browser/PBI05 | 2 | 0 |
| tests/Browser/PBI06 | 3 | 4 |
| tests/Browser/PBI07 | 13 | 6 |
| tests/Browser/PBI08 | 12 | 9 |
| tests/Browser/PBI09 | 4 | 2 |
| tests/Browser/PBI10 | 5 | 5 |
| tests/Browser/PBI11 | 5 | 2 |
| tests/Browser/PBI12 | 10 | 2 |
| tests/Browser/PBI13 | 4 | 2 |
| tests/Browser/PBI14 | 2 | 2 |
| tests/Browser/PBI15 | 2 | 2 |
| tests/Browser/PBI16 | 2 | 0 |
| tests/Browser/PBI17 | 3 | 0 |
| tests/Browser/PBI18 | 1 | 1 |
| tests/Browser/PBI19 | 6 | 5 |
| tests/Browser/PBI20 | 9 | 7 |
| tests/Browser/PBI21 | 9 | 8 |
| tests/Browser/PBI22 | 5 | 3 |
| tests/Browser/PBI23 | 7 | 6 |
| tests/Browser/PBI24 | 6 | 4 |
| tests/Browser/Pages | 0 | 0 |
| tests/Feature | 8 | 7 |
| tests/Support | 3 | 2 |
| tests/Unit | 0 | 0 |

## Tahap keempat · Duplikasi pada tes

Duplikasi P3 pada tes turun dari 32 ke 7. Seluruh P3 di tests turun dari 83 ke 59. Untuk semua scope, P3 turun dari 93 ke 69, P4 dari 207 ke 192, dan P5 berubah dari 524 ke 521. Total temuan turun dari 824 ke 782. P1 dan P2 tetap nol.

| Scope tes | Duplikasi P3 sebelum | Sesudah |
|---|---:|---:|
| tests/Browser | 1 | 0 |
| tests/Browser/PBI03 | 1 | 0 |
| tests/Browser/PBI07 | 5 | 0 |
| tests/Browser/PBI08 | 9 | 0 |
| tests/Browser/PBI10 | 3 | 1 |
| tests/Browser/PBI11 | 1 | 0 |
| tests/Browser/PBI20 | 3 | 2 |
| tests/Browser/PBI21 | 4 | 2 |
| tests/Browser/PBI22 | 1 | 0 |
| tests/Browser/PBI23 | 2 | 1 |
| tests/Browser/PBI24 | 1 | 0 |
| tests/Support | 1 | 1 |

- Peta dan PBI03 memakai ulang insertRegion serta pemeriksaan baris yang tidak memiliki koordinat. Chrome headless tersedia melalui PPL_DUSK_HEADLESS=1. Perilaku bawaan tetap sama.
- PBI07 memisahkan penghapusan data uji lokal dari pembersihan R2. PBI08 berbagi pemeriksaan ringkasan, penolakan foto, pengiriman ulang dan pembatalan transaksi. Pengujian pengiriman langsung tetap dibedakan dari pengiriman melalui ringkasan.
- PBI10 memakai pemeriksaan bersama untuk visibilitas tiket dan baris pertama. Explorer menandai rantai pemanggilan Dusk di PBI10DuskSupport sebagai P3. PBI11 memakai satu fungsi untuk menyiapkan dua pengajuan. TC-11-01 kini membuka pengajuan.riwayat.show dari daftar dan tetap memeriksa status serta catatan di pengajuan.terkirim.
- PBI20 membagi skema users dan wilayah melalui CandidateSchema. Hanya tes browser yang memakai kolom lokasi tambahan. PBI21 berbagi pengisian survei dan pembukaan formulir. PBI22 memeriksa pesan validasi dengan daftar nilai yang diharapkan. PBI23 dan PBI24 memakai ulang langkah masuk dengan kata sandi lama dan pembuatan profil.

### Duplikasi P3 yang masih terdeteksi

Temuan ini perlu ditinjau per kasus. Contohnya, dua baris data pengujian filter memakai format serupa tetapi berbeda status dan tanggal. Kolom tiap tabel dalam PBI24Fixture juga mengikuti skema masing-masing.

- tests/Browser/PBI10 / TC1009_FilterStatusDanPeriodeTest
- tests/Browser/PBI20 / TC_PBI20_07_MengeluarkanKandidatTest
- tests/Browser/PBI20 / TC_PBI20_08_MemvalidasiHakAksesDanMasterWilayahTest
- tests/Browser/PBI21 / TC2105Test
- tests/Browser/PBI21 / TC2115Test
- tests/Browser/PBI23 / TC2304Test
- tests/Support / PBI24Fixture

## Tahap kelima · Message Chains pada tes

Dari 17 temuan Message Chains P3 di folder tests, tidak ada lagi yang berprioritas P3. Pada seluruh folder tes masih terdapat 39 temuan Message Chains P4 dan 161 P5. Kode analyzer, ambang batas, dan cakupan tidak berubah.

P3 di seluruh proyek turun dari 69 ke 51. Satu temuan duplikasi di TC PBI20-08 ikut turun dari P3 setelah perubahan di TC PBI20-04. P4 naik dari 192 ke 205, sedangkan P5 tetap 521. Total turun dari 782 ke 777. Angka ini menunjukkan perubahan hasil deteksi, bukan jumlah bug yang diperbaiki.

| Berkas atau kelas tes | Sebelum | Sesudah |
|---|---|---|
| Tests/Browser/PBI01/PBI01Test.php | P3 | P4 |
| Tests/Browser/PBI06/PBI06LocationSupport.php | P3 | P4 |
| Tests/Browser/PBI06/PBI06Test.php | P3 | P5 |
| Tests/Browser/PBI07/SignsInForSubmission.php | P3 | Tidak terdeteksi |
| Tests/Browser/PBI09/PBI09DuskSupport.php | P3 | P4 |
| Tests/Browser/PBI10/PBI10DuskSupport.php | P3 | P4 |
| Tests/Browser/PBI12/PBI12TestCase.php | P3 | P4 |
| Tests/Browser/PBI19/PBI19DashboardRegressionTest.php | P3 | Tidak terdeteksi |
| Tests/Browser/PBI19/TC_PBI19_01_MelihatDashboardDanMenggunakanFilterTest.php | P3 | P4 |
| Tests/Browser/PBI20/PBI20DuskSupport.php | P3 | P4 |
| Tests/Browser/PBI20/TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest.php | P3 | P4 |
| Tests/Browser/PBI21/PBI21TestCase.php | P3 | Tidak terdeteksi |
| Tests/Browser/PBI23/PBI23TestCase.php | P3 | P4 |
| Tests/Browser/PBI24/PBI24TestCase.php | P3 | Tidak terdeteksi |
| Tests/Feature/AdminUserManagementTest.php | P3 | P4 |
| Tests/Feature/GovernmentDashboardTest.php | P3 | P5 |
| Tests/Feature/PengajuanHistoryTest.php | P3 | P4 |

- PBI01 memusatkan konfirmasi pembatalan. PBI06, PBI07, PBI09 dan PBI10 memisahkan pengisian formulir, perpindahan halaman dan pemeriksaan tampilan.
- PBI12 memakai submitCredentials pada dua jalur login. Penolakan login memakai withFreshSession untuk membersihkan sesi dan mempertahankan jeda setelah tes.
- PBI19 dan PBI20 memisahkan tindakan pengguna, waktu tunggu, dan pemeriksaan isi dashboard serta rincian kandidat.
- PBI21, PBI23 dan PBI24 memisahkan tahap pengisian, pratinjau dan konfirmasi. PBI23 mendefinisikan tiga relasi pengguna melalui satu daftar tabel dan nama kolom. Batasan restrictOnDelete tetap berlaku.
- AdminUserManagementTest, GovernmentDashboardTest dan PengajuanHistoryTest menyimpan respons HTTP sebelum memeriksa status, konten, dan nilai JSON.

## Perubahan pada tes

| Scope | Perubahan |
|---|---|
| PBI03 | Satukan pemeriksaan wilayah tanpa koordinat di MapDuskTestCase. |
| PBI06 | PBI06LocationSupport menyiapkan server, SQLite, skema, login, dan pengisian lokasi untuk delapan kasus terpisah. |
| PBI07 dan PBI08 | Gunakan SubmissionFixture untuk data pengguna, draf, lokasi dan bukti. Pisahkan login, unggah berkas, pengiriman dari ringkasan, dan pemeriksaan draf. |
| PBI09 dan PBI10 | Pisahkan server uji dari skenario pengiriman dan riwayat. Gunakan ulang pemeriksaan penolakan dan pengiriman draf. Variabel PPL_DUSK_HEADLESS=1 mengaktifkan Chrome tanpa jendela hanya untuk dua lingkungan ini. Cara tampil bawaan tetap sama. |
| PBI11 dan PBI12 | Pisahkan skema dan data uji dari proses login. PBI12 memakai profil SQLite dengan izin wilayah.view agar kasus pengguna tanpa akses dashboard tetap menguji rute /pemerintah/wilayah. |
| PBI15 dan PBI17 | Kelompokkan kondisi akses, data transisi, dan hasil HTTP yang diharapkan. Pisahkan navigasi edukasi dan pembuatan data uji. |
| PBI19 dan PBI20 | Pisahkan pembuatan pengajuan untuk simulasi penyegaran peta dan penyiapan akses tindak lanjut kandidat. |
| PBI21 dan PBI22 | Pisahkan lingkungan server, pembuatan data progres, penolakan perubahan, dan pemeriksaan pratinjau. |
| PBI23 | Kelompokkan token uji dengan data permintaan. Helper memindahkannya ke header sebelum mengirim JSON. |
| Feature | Pecah pembuatan tabel GovernmentDashboardTest dan tambah skenario redirect di PublicNavigationTest. |

## Verifikasi

- Tahap kelima mempertahankan 329 nama tes pada suite Dusk. Pemeriksaan sintaks lulus pada 17 berkas. Perbandingan struktur kode melalui PHP-Parser menunjukkan nama dan argumen 1.138 panggilan assert dalam urutan sumber tetap sama pada setiap berkas. Jumlah ini merupakan hitungan statis, terpisah dari assertion yang dijalankan PHPUnit.
- Lima tes Dusk Chrome headless lulus dengan SQLite sementara dan 52 assertion. Kasusnya meliputi TC-10-02, TC-12-01, TC-12-04, dashboard PBI19 dan detail kandidat TC-20-04. Sebanyak 324 kasus lainnya tidak dijalankan ulang pada tahap kelima.
- PHP lint lulus untuk 59 berkas PHP yang berubah pada tahap keempat. Pada tahap sebelumnya, 203 berkas lulus. Pemeriksaan git diff --check pada app dan tests lulus.
- PHPUnit unit dan fitur lulus dengan SQLite dalam memori, 137 tes dan 1.356 assertion. PublicNavigationTest mencakup pemeriksaan jalur setelah login.
- Pada tahap keempat, daftar 329 kasus Dusk tetap sama. Delapan kasus Chrome headless lulus (TC-03-05, TC-03-06, TC-10-02, TC-10-03, TC-10-04, TC-10-06, TC-10-07 dan TC-11-01). TC-03-05 sempat timeout lalu lulus tanpa mengubah batas waktu. TC-11-01 lulus setelah penyesuaian rute dan tabel sementara.
- Tujuh kasus HTTP PBI08 (06, 08, 09, 11, 12, 13, 15) lulus dengan SQLite sementara menggunakan skema pengujian PBI09. Empat tes backend PBI20 lulus dengan 52 assertion. Total 19 dari 329 kasus dijalankan pada tahap ini. TiDB dan R2 yang sebenarnya tidak digunakan.
- Tahap ketiga mempertahankan 329 nama kasus Dusk. Dua kasus Chrome headless dengan SQLite sementara lulus dengan 13 assertion, yaitu TC-11-02 (urutan riwayat) dan TC-12-01 (login masyarakat). Sebanyak 327 kasus lain belum dijalankan ulang pada tahap ini.
- Hasil di bawah ini berasal dari tahap P2 sebelum refactoring tes P3.
- PBI12 lulus seluruhnya, 30 kasus dan 132 assertion. PBI09 dan PBI10 lulus pada 10 skenario terpilih dengan 70 assertion.
- PBI11 lulus pada skenario penolakan akses ke pengajuan milik pengguna lain. Total 41 kasus Dusk berbeda dijalankan dari 329 kasus terdaftar.
- Pada tahap P2, sebanyak 288 kasus Dusk lainnya belum dijalankan. Perintah yang dapat menulis ke TiDB, R2, dan layanan eksternal tidak diuji pada layanan nyata. Migrasi lama dan aturan deteksi tidak diubah.

## Hasil per scope

| Folder | Awal | Akhir | P1 | P2 | P3 | P4 | P5 |
|---|---:|---:|---:|---:|---:|---:|---:|
| app/Console/Commands | 16 | 14 | 0 | 0 | 0 | 6 | 8 |
| app/Events | 3 | 3 | 0 | 0 | 0 | 1 | 2 |
| app/Http/Controllers | 57 | 44 | 0 | 0 | 1 | 29 | 14 |
| app/Http/Middleware | 7 | 5 | 0 | 0 | 0 | 0 | 5 |
| app/Http/Requests | 16 | 10 | 0 | 0 | 4 | 0 | 6 |
| app/Listeners | 1 | 1 | 0 | 0 | 0 | 0 | 1 |
| app/Models | 16 | 13 | 0 | 0 | 0 | 1 | 12 |
| app/Providers | 1 | 1 | 0 | 0 | 0 | 0 | 1 |
| app/Services | 37 | 36 | 0 | 0 | 0 | 20 | 16 |
| app/Services/Map | 9 | 8 | 0 | 0 | 0 | 5 | 3 |
| app/Services/Pengajuan | 5 | 4 | 0 | 0 | 0 | 1 | 3 |
| app/Services/ProgresElektrifikasi | 2 | 2 | 0 | 0 | 0 | 0 | 2 |
| database/factories | 1 | 1 | 0 | 0 | 0 | 0 | 1 |
| database/migrations | 36 | 36 | 0 | 0 | 5 | 7 | 24 |
| database/seeders | 1 | 1 | 0 | 0 | 0 | 0 | 1 |
| tests | 1 | 1 | 0 | 0 | 0 | 0 | 1 |
| tests/Browser | 9 | 9 | 0 | 0 | 1 | 3 | 5 |
| tests/Browser/PBI01 | 4 | 6 | 0 | 0 | 0 | 6 | 0 |
| tests/Browser/PBI02 | 5 | 6 | 0 | 0 | 0 | 4 | 2 |
| tests/Browser/PBI03 | 20 | 15 | 0 | 0 | 0 | 0 | 15 |
| tests/Browser/PBI04 | 12 | 12 | 0 | 0 | 0 | 0 | 12 |
| tests/Browser/PBI05 | 15 | 13 | 0 | 0 | 0 | 0 | 13 |
| tests/Browser/PBI06 | 41 | 17 | 0 | 0 | 2 | 3 | 12 |
| tests/Browser/PBI07 | 84 | 35 | 0 | 0 | 0 | 9 | 26 |
| tests/Browser/PBI08 | 72 | 26 | 0 | 0 | 0 | 6 | 20 |
| tests/Browser/PBI09 | 38 | 17 | 0 | 0 | 1 | 4 | 12 |
| tests/Browser/PBI10 | 39 | 20 | 0 | 0 | 3 | 4 | 13 |
| tests/Browser/PBI11 | 27 | 24 | 0 | 0 | 1 | 8 | 15 |
| tests/Browser/PBI12 | 36 | 26 | 0 | 0 | 1 | 8 | 17 |
| tests/Browser/PBI13 | 31 | 30 | 0 | 0 | 2 | 3 | 25 |
| tests/Browser/PBI14 | 25 | 25 | 0 | 0 | 2 | 0 | 23 |
| tests/Browser/PBI15 | 21 | 21 | 0 | 0 | 2 | 3 | 16 |
| tests/Browser/PBI16 | 14 | 15 | 0 | 0 | 0 | 8 | 7 |
| tests/Browser/PBI17 | 18 | 20 | 0 | 0 | 0 | 6 | 14 |
| tests/Browser/PBI18 | 25 | 25 | 0 | 0 | 1 | 0 | 24 |
| tests/Browser/PBI19 | 21 | 21 | 0 | 0 | 3 | 5 | 13 |
| tests/Browser/PBI20 | 31 | 32 | 0 | 0 | 3 | 12 | 17 |
| tests/Browser/PBI21 | 39 | 38 | 0 | 0 | 5 | 7 | 26 |
| tests/Browser/PBI22 | 30 | 26 | 0 | 0 | 2 | 4 | 20 |
| tests/Browser/PBI23 | 42 | 39 | 0 | 0 | 4 | 10 | 25 |
| tests/Browser/PBI24 | 37 | 33 | 0 | 0 | 2 | 3 | 28 |
| tests/Browser/Pages | 2 | 2 | 0 | 0 | 0 | 0 | 2 |
| tests/Feature | 25 | 25 | 0 | 0 | 4 | 12 | 9 |
| tests/Support | 7 | 15 | 0 | 0 | 2 | 7 | 6 |
| tests/Unit | 4 | 4 | 0 | 0 | 0 | 0 | 4 |

## Peninjauan yang tersisa

Gunakan [daftar temuan tersisa](temuan-code-smell.csv) untuk memfilter prioritas, folder, berkas, metode, dan bukti. [Daftar perubahan](perubahan-code-smell.csv) mencantumkan setiap berkas yang diubah dan metode yang ditambah, dipindah, atau disunting.

1. Lima temuan P3 di aplikasi dipertahankan setelah peninjauan. P3 di luar aplikasi dicatat terpisah di CSV.
2. Periksa setiap dugaan duplikasi pada aturan validasi berdasarkan arti aturannya. Dua array dengan bentuk serupa dapat mewakili kebijakan berbeda.
3. Pertahankan kasus uji mandiri, kelas dasar Laravel, dan riwayat migrasi bila bentuk tersebut dibutuhkan. Tinjau Lazy Class dan Message Chains secara manual pada tes Dusk dan kueri Eloquent. Temuan tersebut belum ditetapkan sebagai positif palsu secara massal.
4. Lakukan pemindaian ulang dengan npm run smell dari root, kemudian muat ulang Explorer. Pemindaian ini menilai kode PHP dalam scope Explorer. Hasilnya tidak menilai keamanan dependensi atau kredensial.
