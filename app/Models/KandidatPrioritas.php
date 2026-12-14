<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KandidatPrioritas extends Model
{
    protected $table = 'kandidat_prioritas';

    protected $fillable = [
        'wilayah_id',
        'posisi',
        'catatan_pertimbangan',
        'nama_wilayah_snapshot',
        'kode_referensi_snapshot',
    ];

    protected function casts(): array
    {
        return ['posisi' => 'integer'];
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'wilayah_id');
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(RiwayatKandidatPrioritas::class, 'kandidat_id');
    }

    public function regionIdentity(): array
    {
        $region = $this->wilayah;

        return [
            'wilayah_tersedia' => $region !== null,
            'nama_wilayah' => $region?->nama_wilayah ?? $this->nama_wilayah_snapshot,
            'kode_referensi' => $region ? $region->kode_referensi : $this->kode_referensi_snapshot,
        ];
    }

    public function snapshot(): array
    {
        return $this->only([
            'wilayah_id', 'posisi', 'catatan_pertimbangan', 'nama_wilayah_snapshot', 'kode_referensi_snapshot',
        ]);
    }

    public function catat(int|string $actor, string $action, ?array $before): void
    {
        $this->riwayat()->create([
            'user_id' => $actor,
            'jenis_aktivitas' => $action,
            'waktu_aktivitas' => now(),
            'data_sebelum' => $before,
            'data_sesudah' => $action === 'dikeluarkan' ? null : $this->snapshot(),
        ]);
    }
}
