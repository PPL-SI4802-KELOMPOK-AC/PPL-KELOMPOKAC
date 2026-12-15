# PBI-02 · Menampilkan peta wilayah (KF-01)

Dari direktori utama proyek, pilih satu perintah untuk menjalankan satu skenario di Chrome.
Nama kelas mengikuti nomor PBI-02. ID skenario dan nama screenshot mengikuti KF-01.

| ID | Skenario | Perintah |
| --- | --- | --- |
| TC-01-01 | Periksa peta Jawa Barat, koordinat Mekarjaya dan 25 KK belum berlistrik | `php artisan dusk --filter=TC0201Test` |
| TC-01-02 | Klik Kabupaten Garut, pilih Mekarjaya dan periksa ringkasan desa | `php artisan dusk --filter=TC0202Test` |
| TC-01-03 | Periksa pesan data kosong dan pastikan peta dasar tetap tampil | `php artisan dusk --filter=TC0203Test` |
| TC-01-04 | Pastikan hanya satu dari lima wilayah memiliki lokasi valid | `php artisan dusk --filter=TC0204Test` |
| TC-01-05 | Simulasikan kegagalan tile, klik Coba lagi dan periksa pemulihan peta | `php artisan dusk --filter=TC0205Test` |

Untuk menjalankan kelimanya, gunakan `php artisan dusk tests/Browser/PBI02`.
Perintah ini menggantikan filter lama `PBI02Test`.

## Menjalankan demo

Hentikan server Vite dan jalankan `npm.cmd run build` bila aset belum tersedia.
`PBI02TestCase.php` menyiapkan server lokal, Chrome, data SQLite sementara dan cache terpisah
untuk setiap skenario. Tes dapat dijalankan dalam urutan apa pun tanpa mengubah TiDB.

Jeda bawaan 3 detik per langkah dan 5 detik saat memperlihatkan hasil. Untuk memperlambat
demo, atur jeda dalam milidetik di PowerShell seperti berikut.

```powershell
$env:DUSK_STEP_PAUSE = '5000'
$env:DUSK_RESULT_PAUSE = '10000'
php artisan dusk --filter=TC0202Test
```

Buka terminal baru untuk kembali ke jeda bawaan. Screenshot tampilan browser dan halaman penuh
tersimpan di `tests/Browser/screenshots/PBI02/`. TC-01-05 menyimpan kondisi gagal dan kondisi pulih.

## Hal yang diperiksa

- Peta menggunakan area berwarna untuk kabupaten dan desa. Tes memeriksa koordinat melalui API
  aplikasi serta warna, pilihan area, dan rincian desa di layar.
- TC-01-04 mencakup koordinat kosong, teks, pasangan tidak lengkap, dan nilai di luar batas.
  Keempat desa tetap muncul di daftar dengan lokasi belum tersedia.
- Tile peta dasar menggunakan gambar uji lokal sehingga latar peta tampak polos. TC-01-05
  memblokir tile tersebut di Chrome dan membuka blokir sebelum mencoba ulang. API wilayah tetap aktif.
