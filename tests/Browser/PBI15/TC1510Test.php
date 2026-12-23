<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1510Test extends PBI15TestCase
{
    protected function testServerFlags(): array
    {
        return ['DUSK_TIM_FAIL_HISTORY' => '1'];
    }

    /** TC-15-10 · Rollback jika riwayat gagal ditulis */
    public function test_tc_15_10_rollback_jika_riwayat_gagal_ditulis(): void
    {
        $id = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->press('Simpan draf')
                ->waitFor('@ringkasan-draf');
            $draft = (array) $this->runRows('tindak_lanjut_pengajuan')->sole();
            $this->assertState($id, 'diajukan', 0);
            $this->assertNull($draft['diterapkan_pada']);

            $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForText('Perubahan gagal disimpan. Draf tetap tersedia.')
                ->assertDontSee('uji rollback')->assertSeeIn('@status-pengajuan', 'Diajukan')
                ->assertPresent('@ringkasan-draf');

            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);
        });

        $this->assertState($id, 'diajukan', 0);
        $this->assertSame(0, $this->runRows('notifikasi')->count());
    }
}
