<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1509Test extends PBI15TestCase
{
    public function test_tc_15_09_rejection_reason_is_visible_only_to_the_applicant_among_residents(): void
    {
        $id = $this->submission(self::REJECT, status: 'diperiksa');
        $reason = 'Lokasi yang diajukan berada di luar wilayah pelayanan.';
        $receipt = '/pengajuan/lokasi/terkirim/'.$id;
        $this->browse(function (Browser $browser) use ($id, $reason, $receipt) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->assertSee('Alasan penolakan (dapat dilihat pengusul)')
                ->type('alasan', $reason);
            $this->saveAndApply($browser)->waitForTextIn('@status-pengajuan', 'Ditolak')->assertMissing('@form-tindak-lanjut')
                ->loginAs($this->fixture['society'])->visit($receipt)->assertSee($reason)
                ->loginAs($this->fixture['other'])->visit($receipt)->assertSee('404')->assertDontSee($reason);
        });
        $this->assertState($id, 'ditolak', 1);
    }
}
