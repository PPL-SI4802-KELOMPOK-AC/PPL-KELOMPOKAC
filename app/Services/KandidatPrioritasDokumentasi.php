<?php

namespace App\Services;

use App\Models\BuktiPengajuan;
use App\Models\KandidatPrioritas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class KandidatPrioritasDokumentasi
{
    private const PER_PAGE = 12;

    public function forCandidate(KandidatPrioritas $candidate, int $page): LengthAwarePaginator
    {
        $submittedAt = DB::table('riwayat_status_pengajuan')->selectRaw('MIN(created_at)')
            ->whereColumn('pengajuan_id', 'bukti_pengajuan.pengajuan_id')
            ->where('jenis_tindakan', 'pengajuan_baru')->where('status_baru', 'diajukan');

        $photos = $this->photos($candidate)->select('id', 'pengajuan_id', 'keterangan', 'path_file')
            ->addSelect(['diajukan_pada' => $submittedAt])->withCasts(['diajukan_pada' => 'datetime'])
            ->with('pengajuan:id,nomor_tiket')->lazyByIdDesc(100)->filter($this->hasValidPath(...));

        // Count only valid paths and keep the requested page and the fallback page in memory.
        $total = 0;
        $pagePhotos = [];
        $lastPagePhotos = [];
        foreach ($photos as $photo) {
            if ($total % self::PER_PAGE === 0) {
                $lastPagePhotos = [];
            }
            $lastPagePhotos[] = $photo;
            if (intdiv($total, self::PER_PAGE) + 1 === $page) {
                $pagePhotos[] = $photo;
            }
            $total++;
        }
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));

        return (new LengthAwarePaginator(
            $page > $lastPage ? $lastPagePhotos : $pagePhotos,
            $total,
            self::PER_PAGE,
            min($page, $lastPage),
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        ))->through(fn (BuktiPengajuan $photo) => [
            'url' => route('pemerintah.kandidat-prioritas.dokumentasi.foto', [
                'kandidat' => $candidate->getKey(), 'bukti' => $photo->getKey(),
            ], absolute: false),
            'keterangan' => $photo->keterangan,
            'diajukan_pada' => $photo->diajukan_pada?->timezone('Asia/Jakarta')->toDateString(),
            'nomor_pengajuan' => $photo->pengajuan?->nomor_tiket ?: (string) $photo->pengajuan_id,
        ]);
    }

    public function photo(KandidatPrioritas $candidate, string $id): BuktiPengajuan
    {
        $photo = $this->photos($candidate)->findOrFail($id);
        abort_unless($this->hasValidPath($photo), 404);

        return $photo;
    }

    private function hasValidPath(BuktiPengajuan $photo): bool
    {
        $prefix = 'bukti-pengajuan/'.$photo->pengajuan_id.'/';
        $path = (string) $photo->path_file;

        return str_starts_with($path, $prefix)
            && preg_match('/\A[a-z0-9-]+\.(?:jpe?g|png|webp)\z/i', substr($path, strlen($prefix))) === 1;
    }

    private function photos(KandidatPrioritas $candidate): Builder
    {
        return BuktiPengajuan::query()
            ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
            ->whereHas('pengajuan', fn (Builder $query) => $query->whereNotNull('wilayah_id')
                ->where('wilayah_id', $candidate->wilayah?->getKey())
                ->whereIn('status_terkini', array_keys(GovernmentDashboard::STATUSES)));
    }
}
