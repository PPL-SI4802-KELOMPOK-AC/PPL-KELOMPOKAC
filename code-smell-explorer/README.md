# Audit PPL Kelompok AC

Jalankan dari root proyek di Windows x64 dengan Node.js/npm, Python 3.10 atau lebih baru, dan browser. Analyzer dan launcher Trivy menggunakan library standar Python. Tidak diperlukan instalasi paket pip tambahan.

```powershell
npm run smell
npm run smell:open
npm run trivy
```

Untuk menjalankan kedua analisis sekaligus gunakan `npm run audit:all`.
Launcher `audit.mjs` mencari Python yang dapat dijalankan, termasuk instalasi Python di folder pengguna Windows. Untuk memilih interpreter tertentu, gunakan path lengkap pada sesi PowerShell:

```powershell
$env:TERANGDESA_PYTHON = 'C:\path\to\python.exe'
npm run smell
Remove-Item Env:TERANGDESA_PYTHON
```

Jika kebijakan PowerShell menolak `npm.ps1`, gunakan `npm.cmd run smell`, `npm.cmd run smell:open`, atau `npm.cmd run trivy`.

## Code Smell Explorer

Versi ini disesuaikan dari Code Smell Explorer yang dibagikan untuk praktikum
(proyek asal `yudhiwidyatama/deferredrevenue`, branch `psbtunai-sonnet`).
Analisis PHP dipisahkan per folder. Untuk memilih satu folder gunakan

```powershell
npm run smell -- --list-scopes
npm run smell -- --scope app/Http/Controllers
```

Analisis mencakup file PHP dalam `app`, `database/factories`, `database/seeders`, `database/migrations`, dan `tests`. Dependency vendor, `node_modules`, cache storage, dan aset build berada di luar cakupan analyzer.

Setiap analisis membuat ulang `data.js` dan `sources.js` secara lokal.
Jalankan lagi `npm run smell` tanpa opsi untuk memulihkan semua scope.
`npm run smell:open` membuka `index.html` langsung di Chrome atau Edge jika terpasang, dengan URL file lokal yang menangani spasi pada path. Jika keduanya tidak ditemukan, Windows membuka file menggunakan aplikasi bawaan. Tidak diperlukan server Laravel atau Vite. Muat ulang tab browser setelah membuat laporan. Jangan membagikan
`sources.js` sembarangan karena file itu memuat kode sumber.

## Trivy

Arsip `trivy/trivy-windows-x64.zip` berisi executable lokal yang dikemas
ulang bersama lisensi Apache 2.0 dari
[Trivy 0.77.0](https://github.com/aquasecurity/trivy/releases/tag/v0.77.0).
Pada pemakaian awal, `trivy/run.py` mengekstraknya secara lokal.
Skrip memeriksa SHA-256 executable terhadap salinan tim sebelum menjalankannya.
Jika versi lokal berbeda, pindahkan dulu `trivy/trivy.exe` ke luar project.
Jika executable lokal tidak dapat dibaca, launcher memakai salinan sementara dari arsip yang sama setelah memverifikasi SHA-256.

Trivy memindai filesystem dari root repository menggunakan scanner kerentanan dependency, kesalahan konfigurasi, dan secret. Pada pemakaian pertama atau ketika database kedaluwarsa, diperlukan internet untuk mengambil database dan aturan pemindaian. Tunggu sampai pemindaian selesai dan hasil tampil di terminal.

Dependency Composer dan NPM dipindai melalui lockfile di root. Direktori dependency terpasang (`vendor`, `node_modules`), log dan data runtime (`storage`), riwayat `.git`, aset build, cache tes, dan file laporan yang dihasilkan dikecualikan agar pemindaian berfokus pada source code serta konfigurasi proyek. Lockfile internal dari paket pihak ketiga tidak menjadi target tersendiri.

Jika koneksi internet sedang bermasalah dan database sudah pernah diunduh, pemindaian dapat diuji menggunakan cache lokal dengan `npm run trivy -- --skip-db-update --skip-check-update`. Hasil kerentanan mengikuti tanggal database tersimpan. Trivy memakai aturan konfigurasi bawaan jika cache aturan belum tersedia. Jalankan kembali perintah normal ketika koneksi memungkinkan pembaruan database.

Untuk memeriksa dependency development juga, gunakan `npm run trivy -- --include-dev-deps`. Untuk menyimpan laporan dalam JSON di folder lokal yang diabaikan Git:

```powershell
npm run trivy -- --format json --output trivy/report.json
```

Laporan Trivy dapat memuat informasi sensitif dari konfigurasi atau source code. Simpan laporan secara lokal dan tinjau sebelum dibagikan.
