<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1309Test extends PBI13TestCase
{
    public function test_tc_13_09_petugas_nonaktif_atau_tanpa_izin_ditolak(): void
    {
        $submission = $this->submission('PLTS-UJI-001');

        $this->browse(function (Browser $browser) use ($submission) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE.'/'.$submission->id);

            foreach ([$this->fixture['inactive'], $this->fixture['unpermitted']] as $invalidStaff) {
                $browser->assertSelectMissingOption('staff_id', (string) $invalidStaff->id);
                $this->startRequest($browser, $this->assignmentPath($submission), 'PUT', ['staff_id' => $invalidStaff->id]);
                $response = $this->readResponse($browser);
                $this->assertSame(422, $response['status']);
                $this->assertStringContainsString('Petugas harus aktif dan memiliki izin pemeriksaan.', $response['body']);
                $this->assertDatabaseMissing('inspection_assignments', ['pengajuan_id' => $submission->id]);
            }
        });
    }
}
