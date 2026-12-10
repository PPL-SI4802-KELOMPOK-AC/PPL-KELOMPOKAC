<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1304Test extends PBI13TestCase
{
    public function test_tc_13_04_filter_status_penugasan(): void
    {
        $assigned = $this->submission('PLTS-UJI-001', staff: $this->fixture['first']);
        $unassigned = $this->submission('PLTS-UJI-002');

        $this->browse(function (Browser $browser) use ($assigned, $unassigned) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->select('penugasan', 'assigned')->press('Terapkan')
                ->waitFor($this->row($assigned))->assertMissing($this->row($unassigned))
                ->select('penugasan', 'unassigned')->press('Terapkan')
                ->waitFor($this->row($unassigned))->assertMissing($this->row($assigned));
        });
    }

    public function test_tc_13_04_filter_petugas_tertentu_dan_status_penugasan(): void
    {
        $staff = $this->fixture['first'];
        $matching = $this->submission('PLTS-UJI-001', staff: $staff);
        $other = $this->submission('PLTS-UJI-002', staff: $this->fixture['second']);
        $unassigned = $this->submission('PLTS-UJI-003');

        $this->browse(function (Browser $browser) use ($staff, $matching, $other, $unassigned) {
            $browser->loginAs($this->fixture['coordinator'])->visit(self::QUEUE)
                ->within('.inspection-filters', function (Browser $filter) use ($staff) {
                    $filter->assertPresent('select[name="staff_id"]')
                        ->select('staff_id', (string) $staff->id)->select('penugasan', 'assigned')->press('Terapkan');
                })
                ->waitFor($this->row($matching))->assertMissing($this->row($other))->assertMissing($this->row($unassigned))
                ->within('#inspection-preview', function (Browser $preview) {
                    $preview->select('staff_id', (string) $this->fixture['second']->id)->press('Simpan pengalihan');
                })
                ->waitForText('Penugasan petugas berhasil disimpan.')
                ->assertQueryStringHas('staff_id', (string) $staff->id)
                ->assertQueryStringHas('penugasan', 'assigned')
                ->assertMissing($this->row($matching));
        });
    }
}
