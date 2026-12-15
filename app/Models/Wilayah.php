<?php

namespace App\Models;

use App\Services\Map\Geometry;
use Illuminate\Database\Eloquent\Model;

class Wilayah extends Model
{
    protected static function booted(): void
    {
        $invalidate = function (self $region) {
            $connection = $region->getConnection();
            $callback = fn () => \App\Services\Map\MapSnapshotCache::invalidate();
            if ($connection->transactionLevel() > 0) {
                $connection->afterCommit($callback);
            } else {
                $callback();
            }
        };
        static::saved($invalidate);
        static::deleted($invalidate);
    }

    protected $table = 'wilayah';

    public $timestamps = false;

    protected $fillable = [
        'kode_referensi', 'nama_wilayah', 'tingkat_wilayah', 'alamat_deskriptif',
        'latitude', 'longitude', 'kondisi_listrik', 'jumlah_kk_terdampak',
        'jumlah_warga_terdampak', 'sumber_data', 'data_per_tanggal',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_kk_terdampak' => 'integer',
            'jumlah_warga_terdampak' => 'integer',
        ];
    }

    public function progressSummary(): array
    {
        // KK terdampak bukan target atau capaian KK terlayani.
        return [
            'id' => $this->id, 'nama' => $this->nama_wilayah, 'alamat' => $this->alamat_deskriptif,
            'latitude' => $this->latitude, 'longitude' => $this->longitude,
            'kondisi_listrik' => $this->kondisi_listrik, 'kk_terdampak' => $this->jumlah_kk_terdampak,
        ];
    }

    public function electricityIndicators(): array
    {
        return [
            'kondisi_listrik' => $this->kondisi_listrik,
            'kondisi_listrik_label' => config('wilayah.kondisi_listrik')[$this->kondisi_listrik] ?? $this->kondisi_listrik,
            'jumlah_kk_terdampak' => $this->jumlah_kk_terdampak,
            'jumlah_warga_terdampak' => $this->jumlah_warga_terdampak,
            'sumber_data' => $this->sumber_data,
            'data_per_tanggal' => $this->data_per_tanggal,
        ];
    }

    public function villageCoordinates(): ?array
    {
        $code = $this->kode_referensi;
        if ($this->tingkat_wilayah !== 'desa_kelurahan' || $code === null
            || ! preg_match('/^32\.\d{2}\.\d{2}\.\d{4}$/D', $code)
            || ! is_numeric($this->latitude) || ! is_numeric($this->longitude)) {
            return null;
        }

        $latitude = (float) $this->latitude;
        $longitude = (float) $this->longitude;
        if (! Geometry::validCoordinates($latitude, $longitude)) {
            return null;
        }

        $geometry = Geometry::villageBoundary($code);
        if ($geometry === null || ! Geometry::contains($geometry, [$longitude, $latitude])) {
            return null;
        }

        return ['latitude' => (string) $this->latitude, 'longitude' => (string) $this->longitude];
    }
}
