<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgresElektrifikasi extends Model
{
    private const TAHAP = ['Survei' => 1, 'Pemasangan' => 2, 'Selesai' => 3];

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

    public function validateCompleteness(): void
    {
        $errors = [];
        foreach ([
            'tahap' => 'tahap_progres',
            'tanggal_progres' => 'tanggal_progres',
            'capaian_kk' => 'capaian_kk',
        ] as $field => $column) {
            if ($this->{$column} === null || $this->{$column} === '') {
                $errors[$field] = 'Lengkapi data ini sebelum finalisasi.';
            }
        }
        if ($errors !== []) throw ValidationException::withMessages($errors);
    }

    public function finalizeBy(int $userId, ?self $previous): void
    {
        if ($previous && $this->dikoreksi_dari_id === null) {
            if (self::TAHAP[$this->tahap_progres] < self::TAHAP[$previous->tahap_progres]) {
                throw ValidationException::withMessages(['tahap' => 'Tahap final tidak boleh mundur dari catatan final terbaru.']);
            }
            if ($this->capaian_kk < $previous->capaian_kk) {
                throw ValidationException::withMessages(['capaian_kk' => 'Capaian KK kumulatif tidak boleh lebih rendah dari catatan final terbaru.']);
            }
        }
        if ($this->dikoreksi_dari_id !== null && trim((string) $this->alasan_koreksi) === '') {
            throw ValidationException::withMessages(['alasan_koreksi' => 'Alasan koreksi wajib diisi.']);
        }
        $this->status = 'final';
        $this->finalized_by = $userId;
        $this->finalized_at = now();
        $this->save();
    }

    public function correctionDefaults(): array
    {
        return [
            'tahap' => $this->tahap_progres, 'tanggal_progres' => $this->tanggal_progres?->toDateString(),
            'capaian_kk' => $this->capaian_kk, 'keterangan' => $this->catatan_progres,
        ];
    }

    public function progressDetails(): array
    {
        return [
            'id' => $this->id, 'wilayah_id' => $this->wilayah_id, 'pengajuan_id' => $this->pengajuan_id,
            'tahap' => $this->tahap_progres, 'tanggal_progres' => $this->tanggal_progres?->toDateString(),
            'capaian_kk' => $this->capaian_kk, 'keterangan' => $this->catatan_progres,
            'status' => $this->status, 'dicatat_oleh' => $this->dicatat_oleh,
            'pencatat' => $this->relationLoaded('pencatat') ? $this->pencatat?->name : null,
            'finalized_at' => $this->finalized_at?->toIso8601String(),
            'dikoreksi_dari_id' => $this->dikoreksi_dari_id, 'alasan_koreksi' => $this->alasan_koreksi,
        ];
    }
}
