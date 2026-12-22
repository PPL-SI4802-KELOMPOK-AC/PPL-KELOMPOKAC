<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TindakLanjut extends Model
{
    protected $table = 'tindak_lanjut_pengajuan';

    protected $casts = [
        'versi' => 'integer',
        'hasil_verifikasi_id' => 'integer',
        'diterapkan_pada' => 'datetime',
    ];

    public function sudahDiterapkan(): bool
    {
        return $this->diterapkan_pada !== null;
    }
}
