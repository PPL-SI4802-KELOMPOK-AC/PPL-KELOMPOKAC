# PBI 06 Data lokasi pengajuan

Halaman `/pengajuan/lokasi` tersedia bagi akun dengan role `masyarakat` melalui
autentikasi yang sudah ada. Menu Pengajuan PLTS membuka draft lokasi terakhir milik
akun tersebut. Pembuatan akun tetap mengikuti pengelolaan akun proyek.

Form memuat provinsi Jawa Barat, kabupaten/kota, kecamatan, desa/kelurahan, alamat
rinci, lintang dan bujur. Pilihan administratif menggunakan indeks referensi BIG
yang sudah tersimpan di `public/data/map-boundaries`. Titik dapat dipilih dengan
klik peta, menggeser penanda, tombol titik tengah, atau mengetik koordinat. Peta
dasar memakai konfigurasi tile aplikasi. Koordinat opsional; kedua kolom boleh
kosong dan disimpan sebagai NULL. Jika diisi, lintang dan bujur wajib berpasangan
dan berada di batas referensi Jawa Barat. Tombol Hapus titik mengosongkan keduanya.
Batas desa ditampilkan sebagai panduan, bukan validasi survei.

Simpan draft lokasi menulis `pengajuan_plts` berstatus `draft` dan satu
`lokasi_pengajuan` dalam transaksi. Kode internal draft memakai awalan `DRAFT-`.
Alamat rinci dan empat komponen administratif digabung pada `alamat_deskriptif`
sesuai skema yang sudah ada, lalu dipisahkan kembali saat form dibuka. Draft tidak
langsung ditautkan ke data `wilayah`; wilayah yang belum terdata tetap dapat
dilaporkan. Pengiriman ulang memperbarui draft aktif yang sama. Hanya pemilik yang
dapat mengubahnya dan hanya selama statusnya masih `draft`.

Prasyarat database bersama: enum `pengajuan_plts.status_terkini` telah diperluas
dengan nilai `draft`, dengan seluruh nilai lama dan default `diajukan` dipertahankan.
Kolom `lokasi_pengajuan.latitude` dan `longitude` perlu mengizinkan NULL, dengan
presisi tetap DECIMAL(10,7) dan DECIMAL(11,7). Tidak ada migrasi Laravel yang
dijalankan pada database bersama.

Halaman lokasi dan bukti foto dipisahkan sesuai tahap pengajuan. Tombol Simpan
draft tetap di `/pengajuan/lokasi`; tombol Lanjut ke bukti foto memvalidasi dan
menyimpan lokasi yang sama lalu mengarahkan ke `/pengajuan/lokasi/bukti`.
Halaman bukti hanya dapat dibuka oleh pemilik draft dengan lokasi tersimpan.
Tombol Kembali ke data lokasi membuka form sebelumnya; perubahan lokasi tidak
menghapus foto yang telah tersimpan. Unggah foto berhasil atau gagal kembali ke
halaman bukti. Penanda tahap mengikuti halaman yang dibuka, bukan keberadaan draft.

PBI-07 menyediakan unggah foto pada halaman bukti tersendiri dengan aturan yang
sudah ada (maksimal lima foto, 5 MB per foto). PBI-08 menyediakan tombol Lanjut ke
ringkasan dan pengiriman pengajuan, dijelaskan di [pengiriman-pengajuan.md](pengiriman-pengajuan.md).
Form lokasi tetap tidak menambah field kebutuhan/identitas, aturan minimal dua
foto, hapus foto, riwayat pengguna, notifikasi, atau perubahan status lanjutan.

## Menjalankan satu test case PBI-06 dengan Laravel Dusk

Dari folder proyek, siapkan aset dengan `npm run build`. Dusk memerlukan Chrome
dan ChromeDriver yang versinya cocok. Pada mesin pengembangan dengan Chrome
terpasang, gunakan `php artisan dusk:chrome-driver --detect` jika driver belum
tersedia. Tes ini memulai server Laravel dan memakai SQLite sementara sendiri.

Untuk menjalankan **TC-PBI06-03 saja**:

```sh
php artisan dusk tests/Browser/PBI06/PBI06Test.php --filter=test_pbi06_tc03
```

Ganti nilai `--filter` sesuai skenario berikut. Setiap filter memilih satu metode.

| ID | Filter | Skenario |
| --- | --- | --- |
| TC-PBI06-01 | `test_pbi06_tc01` | Periksa kolom lokasi dan alamat wajib. |
| TC-PBI06-02 | `test_pbi06_tc02` | Simpan, buka kembali, dan ubah draft tanpa koordinat. |
| TC-PBI06-03 | `test_pbi06_tc03` | Pilih, simpan, dan hapus titik pada peta. |
| TC-PBI06-04 | `test_pbi06_tc04` | Lanjut ke bukti, lalu kembali dan periksa lokasi yang tersimpan. |
| TC-PBI06-05 | `test_pbi06_tc05` | Muat ulang daftar wilayah setelah permintaan pertama gagal. |
| TC-PBI06-06 | `test_pbi06_tc06` | Isi lokasi ketika peta dasar gagal dimuat. |
| TC-PBI06-07 | `test_pbi06_tc07` | Gunakan form pada layar 390 px dan 320 px. |

Tambahkan `--browse` untuk menampilkan browser saat demo. Untuk menguji ketujuh
kasus sekaligus, jalankan perintah yang sama tanpa `--filter`.
