<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1516Test extends PBI15TestCase
{
    public function test_tc_15_16_illegal_targets_and_unsubmitted_tickets_are_blocked(): void
    {
        $id = $this->submission(self::CONTINUE);
        $unsubmitted = $this->submission(status: 'draft');
        $this->browse(function (Browser $browser) use ($id, $unsubmitted) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->assertSelected('tindakan', 'diverifikasi');
            foreach (['selesai', 'ditolak'] as $target) {
                $this->postFromBrowser($browser, $id, [422], [
                    'status_awal' => 'diajukan', 'tindakan' => $target, 'alasan' => 'Uji transisi terlarang',
                ]);
            }
            $this->postFromBrowser($browser, $unsubmitted, [404]);
            $browser->visit(self::PAGE.$unsubmitted)->assertMissing('@form-tindak-lanjut');
        });
        $this->assertState($id, 'diajukan', 0);
        $this->assertState($unsubmitted, 'draft', 0);
        $this->assertDatabaseCount('tindak_lanjut_pengajuan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
