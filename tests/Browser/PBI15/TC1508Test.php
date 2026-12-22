<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1508Test extends PBI15TestCase
{
    public function test_tc_15_08_final_result_does_not_unlock_another_submission(): void
    {
        $a = $this->submission(self::CONTINUE);
        $b = $this->submission();
        $this->browse(function (Browser $browser) use ($a) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$a)->assertSelected('tindakan', 'diverifikasi');
        });
        $this->assertVerificationBlocks($b);
        $this->assertState($a, 'diajukan', 0);
    }
}
