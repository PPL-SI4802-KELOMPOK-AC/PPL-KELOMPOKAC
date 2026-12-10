<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgresElektrifikasi extends Model
{
    protected $table = 'progres_elektrifikasi';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'tanggal_progres' => 'date',
            'capaian_kk' => 'integer',
            'finalized_at' => 'datetime',
        ];
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'wilayah_id');
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanPlts::class, 'pengajuan_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function koreksiDari(): BelongsTo
    {
        return $this->belongsTo(self::class, 'dikoreksi_dari_id');
    }
}
