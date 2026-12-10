<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Artikel extends Model
{
    protected $table = 'artikel';

    protected $fillable = ['judul', 'ringkasan', 'isi', 'slug'];

    protected function casts(): array
    {
        return [
            'waktu_terbit' => 'datetime',
            'waktu_terbit_pertama' => 'datetime',
        ];
    }

    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penulis_id');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriEdukasi::class, 'kategori_id');
    }
}
