<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1401Test extends PBI14TestCase
{
    public function test_tc_14_01_daftar_hanya_menampilkan_pekerjaan_sendiri_yang_belum_final(): void
    {
        $own = $this->job();
        $other = $this->submission('PLTS-UJI-PETUGAS-LAIN', staff: $this->fixture['second']);
        $final = $this->submission('PLTS-UJI-SUDAH-FINAL', staff: $this->fixture['first']);
        $this->seedResult($final, final: true);

        $this->browse(function (Browser $browser) use ($own, $other, $final) {
            $browser->loginAs($this->fixture['first'])->visit(self::VERIFICATION)
                ->assertSee($own->nomor_tiket)
                ->assertDontSee($other->nomor_tiket)
                ->assertDontSee($final->nomor_tiket);

            $response = $this->verificationRequest($browser, $this->detailPath($other));
            $this->assertSame(403, $response['status']);
        });
    }
}
