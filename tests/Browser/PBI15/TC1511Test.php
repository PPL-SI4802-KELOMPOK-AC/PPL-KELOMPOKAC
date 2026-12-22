<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1511Test extends PBI15TestCase
{
    /** TC-15-11 · Tolak akses langsung tanpa izin */
    public function test_tc_15_11_tolak_akses_langsung_tanpa_izin(): void
    {
        $id = $this->submission(self::CONTINUE);
        $withoutPermission = $this->fixture['staff']->replicate();
        $withoutPermission->email = 'tanpa-izin@pbi15.example.test';
        $withoutPermission->save();

        $this->browse(function (Browser $browser) use ($id, $withoutPermission) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->press('Simpan draf')->waitFor('@ringkasan-draf')->assertPresent('@terapkan-draf');
            $draft = (array) DB::table('tindak_lanjut_pengajuan')->sole();
            $url = '/draf/'.$draft['id'].'/terapkan';
            $browser->loginAs($withoutPermission)->visit(self::PAGE.$id)
                ->assertSee('403')->assertMissing('@ringkasan-draf')
                ->visit(route('pemerintah.kandidat-prioritas.kelola', absolute: false));
            $this->postFromBrowser($browser, $id, [403], ['versi' => 1], $url);
            $this->assertState($id, 'diajukan', 0);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);

            $browser->loginAs($this->fixture['society'])->visit(self::PAGE.$id)
                ->assertSee('403')->assertMissing('@ringkasan-draf')->visit('/pengajuan/riwayat');
            $this->postFromBrowser($browser, $id, [403], ['versi' => 1], $url);
            $this->assertState($id, 'diajukan', 0);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);

            $browser->logout()->visit(self::PAGE.$id)->assertPathIs('/login');
            $this->postFromBrowser($browser, $id, [401], ['versi' => 1], $url);
            $this->assertState($id, 'diajukan', 0);
            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);
        });

        $this->assertDatabaseCount('notifikasi', 0);
    }
}
