# Automated Testing PBI-19

## Fungsi file

- `PBI19Test.php` adalah titik masuk Laravel Dusk. File ini memuat 12 skenario dari dokumen dan 12 tes regresi Dashboard Pemerintah.
- `PBI19TestCase.php` adalah kelas dasar yang menyiapkan ChromeDriver, server lokal, SQLite sementara, dan data contoh. Kelas ini dipakai oleh `PBI19Test.php`.
- Setiap file `TC*.php` berisi kode untuk satu skenario. Gunakan `--filter` pada `PBI19Test.php` untuk menjalankannya secara terpisah.

## Persiapan

1. Buka PowerShell dari root proyek, yaitu folder yang berisi file `artisan`.
2. Jika aset belum dibangun atau frontend baru berubah, jalankan `npm.cmd run build`. Vite dev boleh tetap aktif karena server Dusk memakai aset hasil build.
3. Untuk demo dengan Chrome terlihat, jalankan pengaturan berikut di terminal yang sama.

```powershell
$env:PBI19_HEADLESS = '0'
$env:DUSK_STEP_PAUSE = '2000'
```

`DUSK_STEP_PAUSE` menambahkan jeda dalam milidetik sebelum tangkapan layar pada skenario yang memanggil fungsi capture. Suite menyiapkan dan membersihkan SQLite sementara secara otomatis.

## Menjalankan semua tes

```powershell
php artisan dusk tests/Browser/PBI19/PBI19Test.php
```

Hasil verifikasi terakhir di Chrome dengan SQLite sementara adalah **24 tes lulus, 526 assertions**.

## Menjalankan satu skenario

Salin satu perintah sesuai skenario yang ingin didemokan. Tunggu hasil `1 passed` sebelum menjalankan skenario berikutnya.

```powershell
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1901
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1902
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1903
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1904
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1905
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1906
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1907
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1908
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1909
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1910
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1911a
php artisan dusk tests/Browser/PBI19/PBI19Test.php --filter=test_tc_pbi1911b
```

| ID | File skenario |
|---|---|
| TC-PBI19-01 | `TC1901MelihatDashboard.php` |
| TC-PBI19-02 | `TC1902MenggunakanFilterDashboard.php` |
| TC-PBI19-03 | `TC1903MenyimpanTampilanDashboard.php` |
| TC-PBI19-04 | `TC1904ValidasiFilterTidakValid.php` |
| TC-PBI19-05 | `TC1905MelihatDaftarTampilanTersimpan.php` |
| TC-PBI19-06 | `TC1906MembukaTampilanTersimpan.php` |
| TC-PBI19-07 | `TC1907MemastikanIndikatorMenggunakanDataTerbaru.php` |
| TC-PBI19-08 | `TC1908MengubahTampilanTersimpan.php` |
| TC-PBI19-09 | `TC1909MenghapusTampilanTersimpan.php` |
| TC-PBI19-10 | `TC1910MengaksesTampilanMilikPetugasLain.php` |
| TC-PBI19-11a | `TC1911AMenampilkanNilaiIndikatorNol.php` |
| TC-PBI19-11b | `TC1911BMenampilkanDataTidakTersedia.php` |

## Bukti GUI dan kendala umum

- Tangkapan layar tersimpan di `tests/Browser/screenshots/`. Untuk bukti peta dan checkpoint, lihat `PBI19-TC-19-06-peta-dan-detail-desa.png` setelah menjalankan skenario 06.
- Jika muncul pesan **Aset Dusk belum tersedia**, jalankan `npm.cmd run build` lalu ulangi tes.
- Jika Chrome tidak terlihat, pastikan `PBI19_HEADLESS` bernilai `0` di terminal yang menjalankan tes.
- Peringatan TTY Windows dapat disembunyikan dengan menambahkan `--without-tty`. Untuk menentukan hasil, lihat ringkasan `passed` atau `failed` di akhir.
