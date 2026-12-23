<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;

trait ProgressFixture
{
    use CatalogRegionFixture;

    private ?int $newSubmissionId = null;

    private function newSubmission(object $region, int $userId): int
    {
        $this->newSubmissionId = DB::table('pengajuan_plts')->insertGetId([
            'nomor_tiket' => $this->runMarker, 'user_id' => $userId,
            'wilayah_id' => $region->id, 'ringkasan_pengajuan' => $this->runMarker,
            'status_terkini' => 'diajukan', 'status_diperbarui_pada' => now(),
        ]);

        return $this->newSubmissionId;
    }

    private function removeNewSources(): void
    {
        if ($this->newSubmissionId !== null) {
            DB::table('pengajuan_plts')->where('id', $this->newSubmissionId)
                ->where('nomor_tiket', $this->runMarker)->delete();
        }
        $this->removeUnusedCatalogRegions();
    }
}
