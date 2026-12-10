<?php

namespace Tests\Browser\PBI13;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1303Test extends PBI13TestCase
{
    public function test_tc_13_03_pengalihan_mempertahankan_satu_penugasan_aktif(): void
    {
        $submission = $this->submission('PLTS-UJI-001', staff: $this->fixture['first']);
        $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $submission->id);
        $assignmentId = $assignment->value('id');
        $replacement = $this->fixture['second'];

        $this->browse(function (Browser $browser) use ($submission, $replacement) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE.'/'.$submission->id)
                ->select('staff_id', (string) $replacement->id)->press('Simpan pengalihan')
                ->waitForText('Penugasan petugas berhasil disimpan.')->assertSelected('staff_id', (string) $replacement->id)
                ->visit(self::QUEUE)->assertSeeIn($this->row($submission), $replacement->name);
        });

        $this->assertSame(1, $assignment->count());
        $this->assertDatabaseHas('inspection_assignments', ['id' => $assignmentId, 'pengajuan_id' => $submission->id, 'staff_id' => $replacement->id]);
    }
}
