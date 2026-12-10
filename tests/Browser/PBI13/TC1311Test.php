<?php

namespace Tests\Browser\PBI13;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1311Test extends PBI13TestCase
{
    public function test_tc_13_11_pengajuan_final_menolak_pelepasan_penugasan(): void
    {
        $staff = $this->fixture['first'];
        $submission = $this->submission('PLTS-UJI-001', 'diverifikasi', $staff);
        DB::table('verification_results')->insert([
            'pengajuan_id' => $submission->id, 'is_final' => true, 'outcome' => 'layak',
            'finalized_by' => $staff->id, 'finalized_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($submission) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE.'/'.$submission->id)
                ->assertSee('Penugasan tidak dapat dilepas.')->assertMissing('.inspection-release');
            $this->startRequest($browser, $this->assignmentPath($submission), 'DELETE');
            $response = $this->readResponse($browser);
            $this->assertSame(422, $response['status']);
            $this->assertStringContainsString('Penugasan tidak dapat dilepas setelah verifikasi final.', $response['body']);
        });

        $this->assertDatabaseHas('inspection_assignments', ['pengajuan_id' => $submission->id, 'staff_id' => $staff->id]);
        $this->assertDatabaseHas('verification_results', ['pengajuan_id' => $submission->id, 'is_final' => true]);
    }
}
