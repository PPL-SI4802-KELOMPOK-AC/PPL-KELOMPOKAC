<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KategoriEdukasi extends Model
{
    protected $table = 'kategori_edukasi';

    protected $fillable = ['nama'];

    public function artikel(): HasMany
    {
        return $this->hasMany(Artikel::class, 'kategori_id');
    }
}
