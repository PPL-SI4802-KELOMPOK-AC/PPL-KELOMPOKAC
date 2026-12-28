# PBI02 | Peta wilayah

Jalankan dari direktori utama proyek. Hentikan Vite dan jalankan `npm run build` jika aset belum siap.
Dusk membuka Chrome dan membuat database SQLite sementara untuk setiap skenario.

| ID | Skenario | Jalankan satu TC |
| --- | --- | --- |
| TC-01-01 | Periksa koordinat Mekarjaya dan area peta | `php artisan dusk --filter=TC01_01Test` |
| TC-01-02 | Pilih area Mekarjaya dan periksa panel informasi | `php artisan dusk --filter=TC01_02Test` |
| TC-01-03 | Buka peta saat data wilayah kosong | `php artisan dusk --filter=TC01_03Test` |
| TC-01-04 | Abaikan koordinat kosong dan tidak valid | `php artisan dusk --filter=TC01_04Test` |
| TC-01-05 | Simulasikan kegagalan tile dan coba muat ulang | `php artisan dusk --filter=TC01_05Test` |

Jalankan seluruh PBI02 dengan `php artisan dusk --filter=PBI02`.
Jeda bawaan per langkah adalah 2 detik. Variabel `DUSK_STEP_PAUSE` mengatur jeda dalam milidetik.
Dusk menyimpan tangkapan layar di `tests/Browser/screenshots/PBI02/`.
