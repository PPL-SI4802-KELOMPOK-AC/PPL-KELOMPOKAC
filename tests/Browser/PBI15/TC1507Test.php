<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1507Test extends PBI15TestCase
{
    /** TC-15-07 · Validasi alasan dan hasil final */
    public function test_tc_15_07_validasi_alasan_dan_hasil_final(): void
    {
        $rejected = $this->submission(self::REJECT, status: 'diperiksa');
        $pending = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($rejected, $pending) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$rejected)
                ->assertSelected('tindakan', 'ditolak');
            $this->saveAndApply($browser)->waitForText('Isi alasan penolakan sebelum menerapkan draf.')
                ->assertSeeIn('@status-pengajuan', 'Diperiksa');

            $browser->visit(self::PAGE.$pending)->press('Simpan draf')->waitFor('@ringkasan-draf');
            DB::table('verification_results')->where('pengajuan_id', $pending)->update(['is_final' => false]);
            $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForText('Hasil verifikasi final belum tersedia untuk pengajuan ini.')
                ->assertSeeIn('@status-pengajuan', 'Diajukan');
        });

        $this->assertState($rejected, 'diperiksa', 0);
        $this->assertState($pending, 'diajukan', 0);
        $this->assertSame(2, $this->runRows('tindak_lanjut_pengajuan')->whereNull('diterapkan_pada')->count());
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
