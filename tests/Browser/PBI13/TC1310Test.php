<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1310Test extends PBI13TestCase
{
    public function test_tc_13_10_draf_tidak_ditemukan_dan_tidak_bisa_ditugaskan(): void
    {
        $submission = $this->submission('DRAF-UJI-001', 'draft');

        $this->browse(function (Browser $browser) use ($submission) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->type('q', $submission->nomor_tiket)->press('Terapkan')
                ->waitForText('Tidak ada pengajuan yang cocok')->assertMissing($this->row($submission));
            $this->startRequest($browser, self::QUEUE.'/'.$submission->id);
            $this->assertSame(404, $this->readResponse($browser)['status']);

            $this->startRequest($browser, $this->assignmentPath($submission), 'PUT', ['staff_id' => $this->fixture['first']->id]);
            $response = $this->readResponse($browser);
            $this->assertSame(422, $response['status']);
            $this->assertStringContainsString('Hanya pengajuan yang menunggu pemeriksaan yang dapat ditugaskan.', $response['body']);
        });

        $this->assertDatabaseMissing('inspection_assignments', ['pengajuan_id' => $submission->id]);
        $this->assertSame('draft', $submission->refresh()->status_terkini);
    }
}
