<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatKandidatPrioritas extends Model
{
    protected $table = 'riwayat_kandidat_prioritas';

    public $timestamps = false;

    protected $fillable = [
        'kandidat_id',
        'user_id',
        'jenis_aktivitas',
        'waktu_aktivitas',
        'data_sebelum',
        'data_sesudah',
    ];

    protected function casts(): array
    {
        return [
            'waktu_aktivitas' => 'datetime',
            'data_sebelum' => 'array',
            'data_sesudah' => 'array',
        ];
    }

    public function kandidat(): BelongsTo
    {
        return $this->belongsTo(KandidatPrioritas::class, 'kandidat_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
