<?php

namespace Tests\Support;

use App\Services\GovernmentDashboardFilters;
use App\Services\Pengajuan\LocationCatalog;
use RuntimeException;
use Tests\Integration\TiDB\PBI19MasterSource;
use Tests\Integration\TiDB\TiDbTestTarget;

final class PBI19TestData
{
    // Ubah ke 'random' untuk memilih satu master valid secara acak saat persiapan rangkaian.
    public const MODE = 'manual';

    public const YEAR = 2026;

    // Hanya dipakai pada mode manual. Kode harus membentuk hierarki katalog dan tersedia di master utama.
    public const MANUAL_REGION = [
        'kabupaten' => '3201',
        'kecamatan' => '32.01.13',
        'desa' => '32.01.13.2005',
    ];

    private const SELECTION_FILE = '/storage/framework/testing/pbi19-region-selection.json';

    private static ?array $selection = null;

    // Nama tampilan terpisah dari filter. {wilayah} mengikuti skenario yang dipilih.
    public const NAMES = [
        'search' => 'Filter pencarian {wilayah}',
        'create' => 'Dashboard Wilayah {wilayah}',
        'read' => 'Pantauan {wilayah} tahun',
        'before_update' => 'Pantauan awal {wilayah}',
        'after_update' => 'Hasil terkini {wilayah}',
        'delete' => 'Pantauan lama {wilayah}',
        'private' => 'Pantauan pribadi {wilayah}',
    ];

    public static function filters(bool $saved = false): array
    {
        // Baik filter dashboard maupun konfigurasi tersimpan menggunakan pilihan yang dibekukan saat persiapan.
        return self::scenario()['filters'];
    }

    public static function updatedFilters(): array
    {
        return ['year' => self::filters()['year'] - 1] + GovernmentDashboardFilters::EMPTY_FILTERS;
    }

    public static function name(string $scenario): string
    {
        $name = str_replace('{wilayah}', self::scenario()['label'], self::NAMES[$scenario]);

        return $scenario === 'read' ? $name.' '.self::filters()['year'] : $name;
    }

    public static function master(): array
    {
        return self::scenario()['master'];
    }

    private static function scenario(): array
    {
        if (self::$selection === null) {
            $path = dirname(__DIR__, 2).self::SELECTION_FILE;
            if (! is_file($path)) {
                throw new RuntimeException('Pilihan wilayah belum disiapkan. Jalankan php tests/Integration/TiDB/prepare-pbi19-region.php.');
            }
            $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            if (($data['fingerprint'] ?? null) !== self::fingerprint() || ($data['database'] ?? null) !== TiDbTestTarget::DATABASE
                || ($data['source_database'] ?? null) !== PBI19MasterSource::DATABASE
                || ! isset($data['filters'], $data['master'], $data['empty_district'], $data['label'])) {
                throw new RuntimeException('Konfigurasi berubah. Jalankan ulang prepare-pbi19-region.php sebelum test.');
            }
            self::$selection = $data;
        }

        return self::$selection;
    }

    public static function emptyDistrict(): string
    {
        return self::scenario()['empty_district'];
    }

    private static function fingerprint(): string
    {
        return hash('sha256', json_encode([PBI19MasterSource::DATABASE, self::MODE, self::YEAR, self::MODE === 'manual' ? self::MANUAL_REGION : null], JSON_THROW_ON_ERROR));
    }

    private static function catalogue(): array
    {
        $root = dirname(__DIR__, 2);
        $villages = array_column(json_decode(file_get_contents($root.'/public/data/map-boundaries/index.json'), true, flags: JSON_THROW_ON_ERROR)['villages'], null, 'code');
        $districts = array_column(array_column(json_decode(file_get_contents($root.'/public/data/map-boundaries/districts.geojson'), true, flags: JSON_THROW_ON_ERROR)['features'], 'properties'), 'name', 'code');

        return [$villages, $districts];
    }

    public static function invalidateSelection(): void
    {
        self::$selection = null;
        self::writeSelection(['status' => 'preparation_pending']);
    }

    private static function writeSelection(array $data): void
    {
        $path = dirname(__DIR__, 2).self::SELECTION_FILE;
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0777, true)) {
            throw new RuntimeException('Folder pilihan pengujian tidak tersedia.');
        }
        if (file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Tidak dapat menyimpan pilihan wilayah lokal.');
        }
    }

    /** Cari nama atau kode pada master yang memiliki hierarki katalog, tanpa mengubah pilihan aktif. */
    public static function findRegions(string $keyword): array
    {
        [$villages, $districts] = self::catalogue();
        $conditions = array_keys((require dirname(__DIR__, 2).'/config/wilayah.php')['kondisi_listrik']);
        $rows = PBI19MasterSource::rows();
        $results = [];
        foreach ($rows as $row) {
            $code = $row['kode_referensi'];
            $district = str_replace('.', '', substr($code, 0, 5));
            if (! isset($villages[$code], $districts[$district])
                || ($row['kondisi_listrik'] !== null && ! in_array($row['kondisi_listrik'], $conditions, true))) {
                continue;
            }
            $village = $villages[$code];
            $result = ['id' => (int) $row['id'], 'kabupaten' => $district, 'nama_kabupaten' => $districts[$district],
                'kecamatan' => substr($code, 0, 8), 'nama_kecamatan' => $village['subdistrict'], 'desa' => $code,
                'nama_desa' => $village['name'], 'kondisi' => $row['kondisi_listrik'] ?? 'unknown'];
            if (mb_stripos(implode(' ', $result), $keyword) !== false) {
                $results[] = $result;
            }
        }

        return $results;
    }

    /** Hanya dipanggil oleh perintah persiapan; tidak ada koneksi TiDB dari Dusk. */
    public static function prepare(): array
    {
        if (! in_array(self::MODE, ['manual', 'random'], true) || self::YEAR < 1901 || self::YEAR > 2100) {
            throw new RuntimeException('MODE harus manual atau random dan YEAR harus antara 1901–2100.');
        }
        $root = dirname(__DIR__, 2);
        [$villages, $districts] = self::catalogue();
        $subdistricts = [];
        foreach ($villages as $code => $village) {
            $district = str_replace('.', '', substr($code, 0, 5));
            $subdistricts[$district][substr($code, 0, 8)] = $village['subdistrict'];
        }
        $conditions = array_keys((require $root.'/config/wilayah.php')['kondisi_listrik']);
        $manual = self::MANUAL_REGION;
        if (self::MODE === 'manual' && (! isset($districts[$manual['kabupaten']], $villages[$manual['desa']])
            || str_replace('.', '', substr($manual['desa'], 0, 5)) !== $manual['kabupaten']
            || substr($manual['desa'], 0, 8) !== $manual['kecamatan'])) {
            throw new RuntimeException('Kode kabupaten, kecamatan, dan desa tidak membentuk hierarki katalog yang valid.');
        }

        $candidates = [];
        foreach (PBI19MasterSource::rows(self::MODE === 'manual' ? $manual['desa'] : null) as $row) {
            $code = $row['kode_referensi'];
            $district = str_replace('.', '', substr($code, 0, 5));
            $condition = $row['kondisi_listrik'];
            if (isset($villages[$code], $districts[$district]) && ($condition === null || in_array($condition, $conditions, true))) {
                $candidates[] = $row;
            }
        }
        if ($candidates === []) {
            throw new RuntimeException('Wilayah pilihan tidak tersedia pada master terangdesa atau kondisi listrik tidak valid. Tidak ada penggantian otomatis.');
        }
        $row = $candidates[self::MODE === 'random' ? random_int(0, count($candidates) - 1) : 0];
        $code = $row['kode_referensi'];
        $village = $villages[$code];
        $district = str_replace('.', '', substr($code, 0, 5));
        $label = $village['name'] === $village['subdistrict'] ? $village['name'] : $village['name'].' '.$village['subdistrict'];
        // Pilih kabupaten lain untuk pengujian cakupan kosong lokal dan pencarian kecamatan yang berbeda.
        $emptyDistrict = null;
        foreach ($subdistricts as $candidateDistrict => $names) {
            if ((string) $candidateDistrict !== $district && ! array_filter($names, fn ($name) => mb_stripos($name, $village['subdistrict']) !== false)) {
                $emptyDistrict = (string) $candidateDistrict;
                break;
            }
        }
        if ($emptyDistrict === null) {
            throw new RuntimeException('Tidak ditemukan kabupaten alternatif untuk regresi pencarian.');
        }
        $data = ['database' => TiDbTestTarget::DATABASE, 'source_database' => PBI19MasterSource::DATABASE, 'fingerprint' => self::fingerprint(), 'mode' => self::MODE, 'eligible' => count($candidates), 'label' => $label,
            'filters' => ['year' => self::YEAR, 'kabupaten' => $district, 'kecamatan' => substr($code, 0, 8), 'desa' => $code, 'kondisi' => $row['kondisi_listrik'] ?? 'unknown'],
            'master' => ['source_id' => (int) $row['id'], 'kode_referensi' => $code, 'catalog_name' => $village['name'], 'nama_wilayah' => $row['nama_wilayah'], 'latitude' => $row['latitude'], 'longitude' => $row['longitude'],
                'jumlah_kk_terdampak' => $row['jumlah_kk_terdampak'] === null ? null : (int) $row['jumlah_kk_terdampak'], 'sumber_data' => $row['sumber_data'], 'data_per_tanggal' => $row['data_per_tanggal']],
            'empty_district' => $emptyDistrict];
        self::writeSelection($data);
        self::$selection = $data;

        return $data;
    }

    // Label berasal dari katalog yang sama dengan dashboard, sehingga kode baru tidak memerlukan hardcode label.
    public static function searchLabels(): array
    {
        $catalog = app(LocationCatalog::class);
        $districts = $catalog->districts();
        $filters = self::filters();
        $emptyDistrict = self::emptyDistrict();
        $options = app(GovernmentDashboardFilters::class)->districtOptions($filters['kabupaten']);
        $village = collect($options['villages'])->firstWhere('code', $filters['desa']);
        $subdistrict = $options['subdistricts'][$filters['kecamatan']] ?? null;
        if (! $village || $village['subdistrict'] !== $filters['kecamatan'] || $subdistrict === null
            || ! isset($districts[$emptyDistrict]) || $emptyDistrict === $filters['kabupaten']) {
            throw new RuntimeException('Periksa hierarki kode wilayah dan kabupaten kosong di PBI19TestData.');
        }

        // Pilih kecamatan lain yang tidak mempunyai desa dengan nama pencarian yang sama.
        $alternate = collect($options['subdistricts'])->first(function ($name, $code) use ($options, $village, $filters) {
            return $code !== $filters['kecamatan'] && ! collect($options['villages'])->contains(
                fn ($entry) => $entry['subdistrict'] === $code && mb_stripos($entry['name'], $village['name']) !== false,
            );
        });
        $otherOptions = app(GovernmentDashboardFilters::class)->districtOptions($emptyDistrict);
        if ($alternate === null || collect($otherOptions['subdistricts'])->contains(fn ($name) => mb_stripos($name, $subdistrict) !== false)) {
            throw new RuntimeException('Pilih hierarki dan kabupaten alternatif yang mendukung skenario pencarian kosong.');
        }

        return ['district' => $districts[$filters['kabupaten']], 'subdistrict' => $subdistrict, 'village' => $village['name'],
            'other_subdistrict' => $alternate, 'other_district' => $districts[$emptyDistrict]];
    }
}
