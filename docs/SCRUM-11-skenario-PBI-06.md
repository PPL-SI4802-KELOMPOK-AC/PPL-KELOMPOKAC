# SCRUM-11 · PBI-06 — Mengisi data lokasi pengajuan

**Tujuan:** Warga dapat memilih wilayah, mengisi alamat, mengelola titik peta opsional, menyimpan draf, dan membuka kembali lokasi saat melanjutkan pengajuan.

**Prasyarat umum:** Aset sudah dibangun, Chrome dan ChromeDriver tersedia dengan versi yang cocok. Setiap filter Laravel Dusk memulai server dan database SQLite uji terpisah serta membuat akun masyarakat aktif. Untuk langkah yang menyebut “pilih wilayah”, gunakan Kabupaten Garut (3205), Kecamatan Cikelet, Desa Awassagara (32.05.30.2010).

## TC-PBI06-01 — Validasi isian wajib

**Jenis:** Validasi formulir

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Buka formulir lokasi dengan akun masyarakat. Biarkan isian lokasi kosong. | Tombol Lanjut ke bukti foto belum aktif. |
| 2 | Pilih Kabupaten Garut, Kecamatan Cikelet, dan Desa Awassagara. Biarkan alamat kosong. | Tombol Lanjut ke bukti foto masih belum aktif. |
| 3 | Isi alamat dengan Kampung Uji. | Tombol Lanjut ke bukti foto menjadi aktif. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc01
```

## TC-PBI06-02 — Simpan dan ubah draf tanpa koordinat

**Jenis:** Normal

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Pilih wilayah dan isi alamat Kampung Uji. Kosongkan lintang dan bujur. Klik Simpan draft. | Muncul pesan Draft lokasi berhasil disimpan. Catat ID draf. |
| 2 | Muat ulang halaman. | Alamat tetap Kampung Uji. Lintang dan bujur tetap kosong. |
| 3 | Ganti alamat menjadi Alamat Revisi, simpan, lalu muat ulang. | Alamat Revisi tampil kembali dan ID draf sama dengan ID awal. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc02
```

## TC-PBI06-03 — Pilih, simpan, dan hapus titik lokasi

**Jenis:** Normal

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Lengkapi wilayah dan alamat. Klik Pilih titik di tengah peta. | Penanda muncul pada peta. |
| 2 | Isi lintang -7,5812 dan bujur 107,6984. Simpan draf dan muat ulang. | Penanda muncul kembali. Nilai yang tersimpan setara dengan -7.5812 dan 107.6984. |
| 3 | Klik Hapus titik. Simpan draf lalu muat ulang. | Lintang dan bujur kembali kosong. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc03
```

## TC-PBI06-04 — Lanjut ke bukti lalu kembali ke lokasi

**Jenis:** Navigasi

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Pilih Desa Awassagara dan isi alamat Kampung Uji. Klik Lanjut ke bukti foto. | Halaman /pengajuan/lokasi/bukti terbuka dan formulir bukti foto tampil. |
| 2 | Klik Kembali ke data lokasi. | Formulir lokasi kembali terbuka. Alamat tetap Kampung Uji dan desa yang terpilih berkode 32.05.30.2010. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc04
```

## TC-PBI06-05 — Muat ulang daftar wilayah setelah gagal

**Jenis:** Gangguan layanan

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Isi wilayah dan alamat. Atur simulasi agar permintaan daftar wilayah berikutnya mengembalikan HTTP 503 satu kali. | Percobaan berikutnya siap diuji dalam kondisi layanan terganggu. |
| 2 | Ganti kabupaten ke kode 3201. | Pilihan desa lama dikosongkan dan tombol coba lagi tampil. |
| 3 | Klik tombol coba lagi setelah layanan tersedia kembali. | Kolom kecamatan aktif kembali. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc05
```

## TC-PBI06-06 — Isi lokasi saat peta dasar gagal dimuat

**Jenis:** Gangguan peta

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Buka formulir pada server uji yang mengembalikan HTTP 404 untuk gambar peta. | Pesan peta dasar gagal dimuat tampil. |
| 2 | Pilih wilayah dan isi alamat Kampung Uji tanpa menambahkan titik. | Lintang tetap kosong dan tombol Lanjut ke bukti foto aktif. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc06
```

## TC-PBI06-07 — Gunakan formulir pada layar kecil

**Jenis:** Tampilan seluler

| No. | Langkah pengujian | Hasil yang diharapkan |
| --- | --- | --- |
| 1 | Lengkapi wilayah serta alamat, lalu atur ukuran jendela browser ke 390 × 900 piksel. | Tombol Simpan draft terlihat dan halaman dapat ditampilkan tanpa menggulir ke samping. |
| 2 | Ubah ukuran jendela menjadi 320 × 900 piksel. | Tombol Simpan draft tetap terlihat dan lebar isi halaman tidak melebihi lebar layar. |

**Jalankan kasus ini**

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc07
```
