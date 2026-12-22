<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1511Test extends PBI15TestCase
{
    public function test_tc_15_11_draft_can_be_reviewed_edited_and_deleted(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->type('alasan', 'Jadwal awal')->press('Simpan draf')
                ->waitFor('@ringkasan-draf')->assertSee('Jadwal awal')
                ->clickLink('Kembali ke daftar tindak lanjut')->waitForLink('PLTS-UJI-1')
                ->assertSee('Draf tersimpan')->clickLink('PLTS-UJI-1')->waitForLink('Ubah draf')
                ->clickLink('Ubah draf')->waitFor('#alasan')->assertInputValue('alasan', 'Jadwal awal')
                ->type('alasan', 'Jadwal revisi')->press('Simpan perubahan')
                ->waitFor('@ringkasan-draf')->refresh()->assertSee('Jadwal revisi')
                ->assertDontSee('Jadwal awal')->press('Terapkan perubahan')->waitForDialog()->dismissDialog();
            $this->assertState($id, 'diajukan', 0);
            $this->assertDatabaseCount('notifikasi', 0);
            $browser->press('Hapus draf')->waitForDialog()->dismissDialog()->refresh()
                ->assertSee('Jadwal revisi')->press('Hapus draf')->waitForDialog()->acceptDialog()
                ->waitForText('Draf dihapus.')->refresh()->assertMissing('@ringkasan-draf')->assertSee('Simpan draf');
        });
        $this->assertDatabaseCount('tindak_lanjut_pengajuan', 0);
        $this->assertState($id, 'diajukan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
