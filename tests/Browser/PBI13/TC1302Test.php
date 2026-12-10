<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1302Test extends PBI13TestCase
{
    public function test_tc_13_02_koordinator_menugaskan_petugas_dan_menyimpan_catatan(): void
    {
        $this->submission('PLTS-UJI-LAIN');
        $submission = $this->submission('PLTS-UJI-001');
        $staff = $this->fixture['first'];
        $note = 'Periksa foto lokasi terlebih dahulu.';

        $this->browse(function (Browser $browser) use ($submission, $staff, $note) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->click($this->row($submission))->waitFor('#inspection-preview[data-submission="'.$submission->id.'"]')
                ->within('#inspection-preview', function (Browser $preview) use ($staff, $note) {
                    $preview->select('staff_id', (string) $staff->id)->type('initial_note', $note)->press('Tugaskan petugas');
                })
                ->waitForText('Penugasan petugas berhasil disimpan.')->assertPathIs(self::QUEUE)
                ->within('#inspection-preview', function (Browser $preview) use ($staff, $note) {
                    $preview->assertSee($staff->name)->assertInputValue('initial_note', $note);
                });
        });

        $this->assertDatabaseHas('inspection_assignments', [
            'pengajuan_id' => $submission->id, 'staff_id' => $staff->id, 'initial_note' => $note,
            'assigned_by' => $this->fixture['coordinator']->id,
        ]);
        $this->assertSame('diajukan', $submission->refresh()->status_terkini);
    }
}
