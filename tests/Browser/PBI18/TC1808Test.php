<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1808Test extends PBI18TestCase
{
    /** TC-18-08 · Tidak membuat notifikasi jika status gagal berubah */
    public function test_tc_18_08_denied_transition_creates_no_notification(): void
    {
        $id = $this->submission(self::REJECT, status: 'diperiksa');
        $this->assertSame(0, $this->runRows('notifikasi')->count());
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->saveAndApply($browser)
                ->waitForTextIn('#follow-up-error', 'Isi alasan penolakan sebelum menerapkan draf.');
            $this->inbox($browser)->assertSee('Kotak masuk kosong.')->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca');
        });
        $this->assertState($id, 'diperiksa', 0);
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
