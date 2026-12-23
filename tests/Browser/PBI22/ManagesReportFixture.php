<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI21\CatalogRegionFixture;

trait ManagesReportFixture
{
    use CatalogRegionFixture;

    private ?string $defaultDistrict = null;

    protected function seedDraft(array $overrides = []): LaporanElektrifikasi
    {
        $draft = new LaporanElektrifikasi($this->validFilters($overrides));
        $draft->user_id = $this->owner->id;
        $draft->save();
        $this->draftIds[] = (int) $draft->id;

        return $draft;
    }

    protected function trackDraftByTitle(string $title): void
    {
        $id = DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', $title)->value('id');
        if ($id !== null) {
            $this->draftIds[] = (int) $id;
            $this->draftIds = array_values(array_unique($this->draftIds));
        }
    }

    /** @return array{id:int,code:string,district:string} */
    protected function fixtureRegion(?string $excludeDistrict = null, bool $forWrite = true): array
    {
        $catalog = app(LocationCatalog::class);
        // Reports may read PBI-21 results, but new source rows belong to PBI-22 only.
        $regions = DB::table('wilayah')->where('kode_referensi', 'like', '32.%')
            ->where(function ($query) use ($forWrite) {
                $query->where('sumber_data', 'like', 'PBI22-TEST-TC%');
                if (! $forWrite) {
                    $query->orWhere('sumber_data', 'like', 'PBI21-AUTO-TC%');
                }
            })->inRandomOrder()->get(['id', 'kode_referensi']);

        // Grow a small pool for source writes so later runs can vary the village.
        if ($forWrite && $regions->count() < 3) {
            $regions = collect();
        }
        foreach ($regions as $region) {
            $code = $region->kode_referensi;
            $district = substr(str_replace('.', '', $code), 0, 4);
            if ($district === $excludeDistrict) continue;
            if (in_array($code, array_column($catalog->villages($district), 'code'), true)) {
                return ['id' => (int) $region->id, 'code' => $code, 'district' => $district];
            }
        }

        $region = $this->createCatalogRegion($excludeDistrict);

        return ['id' => (int) $region->id, 'code' => $region->kode_referensi, 'district' => $region->district];
    }

    /** Create a draft progress source row for TC-22-04. */
    protected function seedDraftProgressFixture(): array
    {
        $region = $this->fixtureRegion();
        $id = DB::table('progres_elektrifikasi')->insertGetId([
            'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
            'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2204 draft fixture',
            'tanggal_progres' => '2026-12-15', 'status' => 'draft', 'capaian_kk' => 987654,
        ]);
        $this->progressFixtureIds[] = (int) $id;

        return ['id' => (int) $id, 'region' => $region];
    }

    /** Create an original final progress and its correction for TC-22-05. */
    protected function seedCorrectionProgressFixture(): array
    {
        $region = $this->fixtureRegion();
        $date = '2026-12-30';

        return DB::transaction(function () use ($region, $date) {
            $originalId = DB::table('progres_elektrifikasi')->insertGetId([
                'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
                'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2205 original fixture',
                'tanggal_progres' => $date, 'status' => 'final', 'capaian_kk' => 111,
                'finalized_by' => $this->owner->id, 'finalized_at' => '2026-12-30 10:00:00',
            ]);
            $this->progressFixtureIds[] = (int) $originalId;

            $correctionId = DB::table('progres_elektrifikasi')->insertGetId([
                'wilayah_id' => $region['id'], 'dicatat_oleh' => $this->owner->id,
                'tahap_progres' => 'Survei', 'catatan_progres' => $this->runMarker.' TC2205 correction fixture',
                'tanggal_progres' => '2026-12-31', 'status' => 'final', 'capaian_kk' => 222,
                'finalized_by' => $this->owner->id, 'finalized_at' => '2026-12-31 10:00:00',
                'dikoreksi_dari_id' => $originalId, 'alasan_koreksi' => $this->runMarker.' fixture correction reason',
            ]);
            $this->progressFixtureIds[] = (int) $correctionId;

            return ['original_id' => (int) $originalId, 'correction_id' => (int) $correctionId, 'region' => $region];
        });
    }

    /** Create one test-owned submission with two status-history rows. */
    protected function seedMultiHistorySubmissionFixture(?array $region = null): int
    {
        $region ??= $this->fixtureRegion();
        $ticket = $this->runMarker;

        return DB::transaction(function () use ($region, $ticket) {
            $submissionId = DB::table('pengajuan_plts')->insertGetId([
                'nomor_tiket' => $ticket, 'user_id' => $this->society->id,
                'wilayah_id' => $region['id'], 'ringkasan_pengajuan' => $this->runMarker.' multi-history fixture',
                'status_terkini' => 'diperiksa', 'status_diperbarui_pada' => '2026-12-15 10:01:00',
            ]);
            $this->submissionFixtureIds[] = (int) $submissionId;

            $firstHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => null, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru',
                'catatan' => $this->runMarker.' initial history fixture', 'created_at' => '2026-12-15 10:00:00',
            ]);
            $this->historyFixtureIds[] = (int) $firstHistoryId;

            $secondHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => 'diajukan', 'status_baru' => 'diperiksa', 'jenis_tindakan' => 'perubahan_status',
                'catatan' => $this->runMarker.' second history fixture', 'created_at' => '2026-12-15 10:01:00',
            ]);
            $this->historyFixtureIds[] = (int) $secondHistoryId;

            return (int) $submissionId;
        });
    }

    private function removeSubmissionFixtures(): void
    {
        // Submission histories must be removed before their test submission.
        $historyIds = DB::table('riwayat_status_pengajuan')
            ->where('diubah_oleh', $this->owner->id)
            ->where('catatan', 'like', $this->runMarker.'%')
            ->pluck('id')->map(fn ($id) => (int) $id)
            ->merge($this->historyFixtureIds)->unique()->values();
        if ($historyIds->isNotEmpty()) {
            DB::table('riwayat_status_pengajuan')->whereIn('id', $historyIds)->delete();
        }

        $submissionIds = DB::table('pengajuan_plts')
            ->where('user_id', $this->society->id)
            ->where('ringkasan_pengajuan', 'like', $this->runMarker.'%')
            ->pluck('id')->map(fn ($id) => (int) $id)
            ->merge($this->submissionFixtureIds)->unique()->values();
        if ($submissionIds->isNotEmpty()) {
            DB::table('pengajuan_plts')->whereIn('id', $submissionIds)->delete();
        }
    }

    private function removeProgressFixtures(): void
    {
        // Remove only progress fixtures created by this test run. Corrections
        // reference their original record, so delete corrections first.
        $progressRows = DB::table('progres_elektrifikasi')
            ->where('dicatat_oleh', $this->owner->id)
            ->where('catatan_progres', 'like', $this->runMarker.'%')
            ->get(['id', 'dikoreksi_dari_id']);
        $progressIds = $progressRows->pluck('id')->map(fn ($id) => (int) $id)
            ->merge($this->progressFixtureIds)->unique()->values();
        $correctionIds = $progressRows->filter(fn ($row) => $row->dikoreksi_dari_id !== null
            && $progressIds->contains((int) $row->dikoreksi_dari_id))->pluck('id')->map(fn ($id) => (int) $id);
        if ($correctionIds->isNotEmpty()) {
            DB::table('progres_elektrifikasi')->whereIn('id', $correctionIds)->delete();
        }
        if ($progressIds->isNotEmpty()) {
            DB::table('progres_elektrifikasi')->whereIn('id', $progressIds)->delete();
        }
    }
}
