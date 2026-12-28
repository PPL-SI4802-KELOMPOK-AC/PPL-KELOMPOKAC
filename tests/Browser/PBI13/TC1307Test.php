<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1307Test extends PBI13TestCase
{
    public function test_tc_13_07_pembatalan_dialog_tidak_melepas_petugas(): void
    {
        $staff = $this->fixture['first'];
        $submission = $this->submission('PLTS-UJI-001', staff: $staff);

        $this->browse(function (Browser $browser) use ($submission, $staff) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE.'/'.$submission->id)
                ->press('Lepaskan penugasan')->waitForDialog()->assertDialogOpened('Lepaskan penugasan petugas ini?')
                ->dismissDialog()->refresh()->assertSelected('staff_id', (string) $staff->id)
                ->assertInputValue('initial_note', 'Catatan awal sebelumnya');
        });

        $this->assertDatabaseHas('inspection_assignments', ['pengajuan_id' => $submission->id, 'staff_id' => $staff->id]);
    }
}
