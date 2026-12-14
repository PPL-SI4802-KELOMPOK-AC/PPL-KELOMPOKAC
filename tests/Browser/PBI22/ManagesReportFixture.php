<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use RuntimeException;

trait ManagesReportFixture
{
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

    /**
     * Pick an existing reportable village; fixtures never create or edit a region.
     *
     * @return array{id:int,code:string,district:string}
     */
    protected function fixtureRegion(): array
    {
        $districts = array_keys(app(LocationCatalog::class)->districts());
        shuffle($districts);

        foreach ($districts as $district) {
            $codes = array_column(app(LocationCatalog::class)->villages((string) $district), 'code');
            if ($codes === []) continue;

            $region = DB::table('wilayah')->whereIn('kode_referensi', $codes)->inRandomOrder()
                ->first(['id', 'kode_referensi']);
            if ($region) {
                return ['id' => (int) $region->id, 'code' => (string) $region->kode_referensi, 'district' => (string) $district];
            }
        }

        throw new RuntimeException('Tidak ditemukan wilayah yang cocok dengan cakupan laporan untuk fixture PBI-22.');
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

    /** Create one test-owned submission with two status-history rows for TC-22-06. */
    protected function seedMultiHistorySubmissionFixture(): int
    {
        $region = $this->fixtureRegion();
        $ticket = $this->runMarker.'-TC2206';

        return DB::transaction(function () use ($region, $ticket) {
            $submissionId = DB::table('pengajuan_plts')->insertGetId([
                'nomor_tiket' => $ticket, 'user_id' => $this->society->id,
                'wilayah_id' => $region['id'], 'ringkasan_pengajuan' => $this->runMarker.' TC2206 multi-history fixture',
                'status_terkini' => 'diperiksa', 'status_diperbarui_pada' => '2026-12-15 10:01:00',
            ]);
            $this->submissionFixtureIds[] = (int) $submissionId;

            $firstHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => null, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru',
                'catatan' => $this->runMarker.' TC2206 initial history fixture', 'created_at' => '2026-12-15 10:00:00',
            ]);
            $this->historyFixtureIds[] = (int) $firstHistoryId;

            $secondHistoryId = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId, 'diubah_oleh' => $this->owner->id,
                'status_sebelumnya' => 'diajukan', 'status_baru' => 'diperiksa', 'jenis_tindakan' => 'perubahan_status',
                'catatan' => $this->runMarker.' TC2206 second history fixture', 'created_at' => '2026-12-15 10:01:00',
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
