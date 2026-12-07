<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class NotifikasiStatusPengajuan extends Model
{
    protected $table = 'notifikasi';

    public $timestamps = false;

    protected $fillable = ['user_id', 'pengajuan_id', 'riwayat_status_id', 'jenis', 'pesan'];

    protected $casts = ['dibaca_pada' => 'datetime', 'dihapus_pada' => 'datetime'];

    public function scopeKotakMasuk(Builder $query, int $penerimaId): Builder
    {
        return $query->where('notifikasi.user_id', $penerimaId)
            ->whereNull('notifikasi.dihapus_pada');
    }
}
