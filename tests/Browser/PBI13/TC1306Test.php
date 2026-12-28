<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1306Test extends PBI13TestCase
{
    public function test_tc_13_06_pelepas_penugasan_mempertahankan_pengajuan_lokasi_dan_bukti(): void
    {
        $submission = $this->submission('PLTS-UJI-001', 'diperiksa', $this->fixture['first'], true);

        $this->browse(function (Browser $browser) use ($submission) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE.'/'.$submission->id)
                ->press('Lepaskan penugasan')->waitForDialog()->assertDialogOpened('Lepaskan penugasan petugas ini?')
                ->acceptDialog()->waitForText('Penugasan berhasil dilepas.');
            $browser->visit(self::QUEUE)->assertSeeIn($this->row($submission), 'Belum ditugaskan');
        });

        $this->assertDatabaseMissing('inspection_assignments', ['pengajuan_id' => $submission->id]);
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission->id, 'status_terkini' => 'diperiksa']);
        $this->assertDatabaseHas('lokasi_pengajuan', ['pengajuan_id' => $submission->id]);
        $this->assertDatabaseHas('bukti_pengajuan', ['pengajuan_id' => $submission->id, 'nama_file_asli' => self::PROOF_NAME]);
    }
}
