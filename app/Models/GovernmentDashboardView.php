<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GovernmentDashboardView extends Model
{
    protected $fillable = ['name', 'normalized_name', 'year', 'kabupaten', 'kecamatan', 'desa', 'kondisi'];

    protected $hidden = ['user_id', 'normalized_name'];

    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function filterLabels(?string $district, array $options, array $conditions): array
    {
        $subdistrict = $options['subdistricts'][$this->kecamatan] ?? null;
        $village = null;
        if ($subdistrict !== null && $this->desa !== null) {
            foreach ($options['villages'] as $record) {
                if ($record['code'] === $this->desa && $record['subdistrict'] === $this->kecamatan) {
                    $village = $record['name'];
                    break;
                }
            }
        }
        $label = fn ($value, $name, $fallback) => $value === null ? $fallback : ($name ?? "$value (tidak tersedia)");

        return [
            'year' => $this->year === null ? 'Semua periode' : "Tahun {$this->year}",
            'kabupaten' => $label($this->kabupaten, $district, 'Semua kabupaten/kota'),
            'kecamatan' => $label($this->kecamatan, $subdistrict, 'Semua kecamatan'),
            'desa' => $label($this->desa, $village, 'Semua desa/kelurahan'),
            'kondisi' => $label($this->kondisi, $this->kondisi === 'unknown'
                ? 'Data belum tersedia' : ($conditions[$this->kondisi] ?? null), 'Semua kondisi listrik'),
        ];
    }
}
