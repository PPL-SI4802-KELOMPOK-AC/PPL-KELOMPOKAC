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

    public function setName(string $name): void
    {
        $this->nama = $name;
        // Pemetaan sederhana menjaga nama_kunci tetap dalam batas 255 karakter.
        $this->nama_kunci = mb_convert_case($name, MB_CASE_LOWER_SIMPLE, 'UTF-8');
    }

    public function hasDuplicateName(): bool
    {
        $query = self::query()->where('nama_kunci', $this->nama_kunci);
        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        return $query->exists();
    }
}
