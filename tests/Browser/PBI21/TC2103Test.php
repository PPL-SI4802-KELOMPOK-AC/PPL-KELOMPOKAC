<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2103Test extends PBI21TestCase
{
    protected const NEEDS_LOCAL_SUBMISSION = true;

    public function test_draf_dapat_memilih_pengajuan_dari_wilayah_yang_sama(): void
    {
        $submission = $this->submissionForRegion($this->regionA, 'PBI21-UJI-LOKAL');
        $this->browse(function (Browser $browser) use ($submission) {
            $this->openNewProgress($browser)
                ->waitFor("option[value=\"$submission\"]")->pause($this->stepPauseMs())
                ->select('pengajuan_id', (string) $submission)->pause($this->stepPauseMs());
            $this->fillSurvey($browser, 'Uji relasi pengajuan')
                ->press('Simpan draf')->waitForText('Draf progres disimpan.');
            $this->trackMarkedProgress();
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['wilayah_id' => $this->regionA, 'pengajuan_id' => $submission, 'status' => 'draft']);
    }
}
