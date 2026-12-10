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
}
