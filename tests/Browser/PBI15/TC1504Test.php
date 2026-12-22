<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1504Test extends PBI15TestCase
{
    public function test_tc_15_04_rejection_requires_reason(): void
    {
        $id = $this->submission(self::REJECT, status: 'diperiksa');
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->saveAndApply($browser)->waitForText('Isi alasan penolakan sebelum menerapkan draf.')
                ->assertSeeIn('@status-pengajuan', 'Diperiksa');
        });
        $this->assertState($id, 'diperiksa', 0);
    }
}
