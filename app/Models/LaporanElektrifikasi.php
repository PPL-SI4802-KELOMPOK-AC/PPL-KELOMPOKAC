<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaporanElektrifikasi extends Model
{
    protected $table = 'laporan_elektrifikasi';

    protected $fillable = ['judul', 'kabupaten', 'status_filter', 'periode_awal', 'periode_akhir'];

    protected function casts(): array
    {
        return ['periode_awal' => 'date', 'periode_akhir' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
