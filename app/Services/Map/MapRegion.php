<?php

namespace App\Services\Map;

use App\Models\Wilayah;

/** Only public map fields belong in a cached record. */
final class MapRegion
{
    public function __construct(private readonly Wilayah $region) {}

    public function administration(): array
    {
        $result = ['district_code' => null, 'district_name' => null, 'subdistrict_name' => null, 'province_name' => null];
        if (preg_match('/^(32)\.(\d{2})\.\d{2}\.\d{4}$/', (string) $this->region->kode_referensi, $code)) {
            $result['district_code'] = $code[1].$code[2];
        }
        // Baca komponen alamat yang eksplisit. Format lain tetap ditampilkan sebagai alamat utuh.
        $parts = array_map('trim', explode(',', $this->region->alamat_deskriptif));
        $count = count($parts);
        if ($count >= 4 && mb_strtoupper($parts[$count - 1]) === 'JAWA BARAT'
            && preg_match('/^(KABUPATEN|KOTA)\s+\S/iu', $parts[$count - 2])) {
            $result['province_name'] = 'JAWA BARAT';
            $result['district_name'] = $parts[$count - 2];
            $result['subdistrict_name'] = $parts[$count - 3] ?: null;
        }

        return $result;
    }

    private function dataYear(): ?int
    {
        if ($this->region->data_per_tanggal && preg_match('/^((?:19|20)\d{2})-\d{2}-\d{2}$/', $this->region->data_per_tanggal, $date)) {
            return (int) $date[1];
        }
        if (preg_match('/(?:periode|tahun)\s*[:=]?\s*((?:19|20)\d{2})\b/iu', $this->region->sumber_data ?? '', $source)) {
            return (int) $source[1];
        }

        return null;
    }

    public function toRecord(array $administration, ?array $point): array
    {
        $conditions = config('wilayah.kondisi_listrik');
        $condition = $this->region->kondisi_listrik;
        $families = $this->region->jumlah_kk_terdampak;
        $category = $families === null ? 'unavailable' : ($families > 0 ? 'has_unserved' : 'no_unserved');
        $year = $this->dataYear();

        return [
            'id' => $this->region->id, 'code' => $this->region->kode_referensi, 'name' => $this->region->nama_wilayah,
            'address' => $this->region->alamat_deskriptif,
            'government' => [
                'condition' => $this->region->kondisi_listrik,
                'condition_label' => $conditions[$condition] ?? ($condition ?: 'Belum diisi'),
                'condition_recorded' => array_key_exists((string) $condition, $conditions), 'affected_kk' => $this->region->jumlah_kk_terdampak,
                'observation_date' => $this->region->data_per_tanggal, 'source' => $this->region->sumber_data,
            ],
            'administration' => $administration,
            'electricity' => [
                'unserved_families' => $families, 'pln_families' => null,
                'year' => $year, 'unit' => 'keluarga', 'source' => $this->region->sumber_data,
            ],
            'category' => $category,
            'location' => $point ? [
                'coordinates' => $point, 'type' => 'village_reference', 'label' => 'Lokasi referensi desa',
                'source' => 'database', 'source_label' => 'Koordinat referensi tersimpan pada database aplikasi',
            ] : null,
            'location_unavailable_reason' => $point ? null : $this->missingLocationReason(),
        ];
    }

    private function missingLocationReason(): string
    {
        return $this->region->latitude === null && $this->region->longitude === null
            ? 'Koordinat wilayah belum tersedia pada database.'
            : 'Koordinat tersimpan tidak lengkap, tidak valid, atau berada di luar batas referensi Jawa Barat.';
    }
}
