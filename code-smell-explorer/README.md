# Audit PPL Kelompok AC

Jalankan dari root project di Windows x64 dengan Python 3.10 dan npm di PATH.

```powershell
npm run smell
npm run smell:open
npm run trivy
```

Untuk menjalankan kedua analisis sekaligus gunakan `npm run audit:all`.
Trivy memerlukan internet untuk mengunduh atau memperbarui database.
Untuk memeriksa dependency development juga, gunakan `npm run trivy -- --include-dev-deps`.

## Code Smell Explorer

Versi ini disesuaikan dari Code Smell Explorer yang dibagikan untuk praktikum
(proyek asal `yudhiwidyatama/deferredrevenue`, branch `psbtunai-sonnet`).
Analisis PHP dipisahkan per folder. Untuk memilih satu folder gunakan

```powershell
npm run smell -- --list-scopes
npm run smell -- --scope app/Http/Controllers
```

Setiap analisis membuat ulang `data.js` dan `sources.js` secara lokal.
Jalankan lagi `npm run smell` tanpa opsi untuk memulihkan semua scope.
Muat ulang tab browser setelah membuat laporan. Jangan membagikan
`sources.js` sembarangan karena file itu memuat kode sumber.

## Trivy

Arsip `trivy/trivy-windows-x64.zip` berisi executable lokal yang dikemas
ulang bersama lisensi Apache 2.0 dari
[Trivy 0.77.0](https://github.com/aquasecurity/trivy/releases/tag/v0.77.0).
Pada pemakaian awal, `trivy/run.py` mengekstraknya secara lokal.
Skrip memeriksa SHA-256 executable terhadap salinan tim sebelum menjalankannya.
Jika versi lokal berbeda, pindahkan dulu `trivy/trivy.exe` ke luar project.
