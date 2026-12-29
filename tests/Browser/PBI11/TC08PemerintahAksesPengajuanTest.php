<?php

namespace Tests\Browser\PBI11;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Dusk\Browser;

class TC08PemerintahAksesPengajuanTest extends PBI11TestCase
{
    /**
     * ID TC: TC-11-08
     * Skenario: Pengguna dengan role Pemerintah mengakses status pengajuan masyarakat.
     * Kondisi awal: Pengguna sudah login sebagai Pemerintah.
     * Hasil yang diharapkan: Sistem menolak akses dengan HTTP 403.
     */
    public function test_government_user_cannot_access_submission_status(): void
    {
        $government = DB::transaction(function () {
            $staff = $this->fixtureUser('Pemerintah PBI11', 'pemerintah');
            $this->grantRegionOnly($staff);

            return $staff;
        });

        $this->assertSame('pemerintah', $government->fresh()->role);
        $this->assertTrue(Hash::check($this->fixturePasswords[$government->email], $government->fresh()->password));

        $this->browse(function (Browser $browser) use ($government) {
            try {
                $this->clearBrowserSession($browser);

                $this->login($browser, $government->email);
                $browser->assertPathIs('/pemerintah/wilayah')
                    ->assertSee('Pemerintah PBI11');

                foreach (['pengajuan.terkirim', 'pengajuan.riwayat.show'] as $route) {
                    $submissionUrl = route($route, ['pengajuan' => $this->fixture['pengajuan']], absolute: false);
                    $browser->visit($submissionUrl)->pause(2000)->assertPathIs($submissionUrl);
                    $this->assertSame(403, $this->navigationStatus($browser));
                }
            } finally {
                $browser->pause(3000);
            }
        });
    }
}
