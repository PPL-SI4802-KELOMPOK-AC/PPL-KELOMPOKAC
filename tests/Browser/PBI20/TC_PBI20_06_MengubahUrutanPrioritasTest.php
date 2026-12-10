<?php

namespace Tests\Browser\PBI20;

use App\Models\KandidatPrioritas;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_06_MengubahUrutanPrioritasTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_06(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $first = $this->candidate('A');
        $second = $this->candidate('B');
        $third = $this->candidate('C');
        $row = '[data-candidate-id="'.$second.'"]';

        $this->browse(function (Browser $browser) use ($actor, $first, $second, $third, $row) {
            $this->open($browser, $actor);
            $browser->waitFor($row)->clickForChange($row.' [data-direction="naik"]')
                ->waitForTextIn($row.' th', '1')->assertDisabled($row.' [data-direction="naik"]')
                ->clickForChange($row.' [data-direction="turun"]')->waitForTextIn($row.' th', '2')
                ->clickForChange($row.' [data-direction="turun"]')->waitForTextIn($row.' th', '3')
                ->assertDisabled($row.' [data-direction="turun"]');

            $this->open($browser);
            $browser->assertScript(
                'Array.from(document.querySelectorAll("[data-rows] tr"), row => row.dataset.candidateId + ":" + row.cells[0].textContent)',
                ["$first:1", "$third:2", "$second:3"],
            );
        });

        $this->assertSame([$first => 1, $third => 2, $second => 3], KandidatPrioritas::orderBy('posisi')->pluck('posisi', 'id')->all());
    }
}
