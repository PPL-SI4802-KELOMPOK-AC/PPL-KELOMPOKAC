# PBI01 | Kelola data wilayah

Jalankan dari direktori utama proyek. Hentikan Vite dan jalankan `npm run build` jika aset belum siap.
Dusk membuka Chrome dan membuat database SQLite sementara untuk setiap skenario.

| ID | Skenario | Jalankan satu TC |
| --- | --- | --- |
| TC-17-01 | Tambah wilayah dan cek petugas pencatat | `php artisan dusk --filter=TC17_01Test` |
| TC-17-02 | Ubah jumlah KK di Mekarjaya dan periksa riwayat pengajuan | `php artisan dusk --filter=TC17_02Test` |
| TC-17-03 | Konfirmasi penghapusan wilayah | `php artisan dusk --filter=TC17_03Test` |
| TC-17-04 | Tolak nama dan alamat kosong | `php artisan dusk --filter=TC17_04Test` |
| TC-17-05 | Tolak koordinat di luar batas | `php artisan dusk --filter=TC17_05Test` |
| TC-17-06 | Batalkan penghapusan wilayah | `php artisan dusk --filter=TC17_06Test` |
| TC-17-07 | Tolak akses Masyarakat dengan HTTP 403 | `php artisan dusk --filter=TC17_07Test` |

Jalankan seluruh PBI01 dengan `php artisan dusk --filter=PBI01`.
Jeda bawaan per langkah adalah 2 detik. Variabel `DUSK_STEP_PAUSE` mengatur jeda dalam milidetik.
Dusk menyimpan tangkapan layar di `tests/Browser/screenshots/PBI01/`.
