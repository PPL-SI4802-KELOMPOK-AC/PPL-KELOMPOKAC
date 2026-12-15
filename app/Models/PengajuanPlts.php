<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PengajuanPlts extends Model
{
    protected $table = 'pengajuan_plts';

    public $timestamps = false;

    public static function firstSubmissionTimes(): Builder
    {
        return DB::table('riwayat_status_pengajuan')
            ->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')
            ->where('jenis_tindakan', 'pengajuan_baru')
            ->where('status_baru', 'diajukan')
            ->groupBy('pengajuan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lokasi(): HasOne
    {
        return $this->hasOne(LokasiPengajuan::class, 'pengajuan_id');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(BuktiPengajuan::class, 'pengajuan_id');
    }

    public static function newDraft(int $userId): self
    {
        $draft = new self;
        $draft->user_id = $userId;
        $draft->nomor_tiket = 'DRAFT-'.Str::uuid();
        $draft->status_terkini = 'draft';
        $draft->status_diperbarui_pada = now();

        return $draft;
    }

    public function markSubmitted(int $actorId): void
    {
        $this->nomor_tiket = 'PLTS-'.now()->format('Ymd').'-'.Str::ulid();
        $this->status_terkini = 'diajukan';
        $this->status_diperbarui_pada = now();
        $this->save();

        DB::table('riwayat_status_pengajuan')->insert([
            'pengajuan_id' => $this->id,
            'diubah_oleh' => $actorId,
            // Draft belum merupakan status penanganan pada enum riwayat.
            'status_sebelumnya' => null,
            'status_baru' => 'diajukan',
            'jenis_tindakan' => 'pengajuan_baru',
            'catatan' => 'Pengusul menyetujui pernyataan kebenaran data dan bersedia dihubungi untuk verifikasi.',
            'created_at' => now(),
        ]);
    }

    public function recordFollowUp(string $next, int $actorId, ?string $reason): int
    {
        $previous = $this->status_terkini;
        $actedAt = now();
        $this->status_terkini = $next;
        $this->status_diperbarui_pada = $actedAt;
        $this->save();

        return DB::table('riwayat_status_pengajuan')->insertGetId([
            'pengajuan_id' => $this->id,
            'diubah_oleh' => $actorId,
            'status_sebelumnya' => $previous,
            'status_baru' => $next,
            'jenis_tindakan' => 'tindak_lanjut',
            'catatan' => $reason,
            'created_at' => $actedAt,
        ]);
    }
}
