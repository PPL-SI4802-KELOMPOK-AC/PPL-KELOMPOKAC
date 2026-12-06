<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

trait TC1903MenyimpanTampilanDashboard
{
    public function test_tc_pbi1903_menyimpan_tampilan_dashboard(): void
    {
        DB::table('wilayah')->where('id', $this->fixture['region'])->update(['kode_referensi' => '32.78.01.1004']);
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->select('kabupaten', '3278')->waitUntil('!document.querySelector("#dashboard-subdistrict").disabled')
                ->select('kecamatan', '32.78.01')->select('desa', '32.78.01.1004')
                ->select('year', '2026')->select('kondisi', 'unknown')->press('Terapkan');
            $this->ready($browser);
            $browser->select('year', '2025')->press('Simpan Tampilan')->waitFor('[data-saved-form]')
                ->assertSeeIn('[data-saved-scope]', 'Tahun 2026')
                ->assertScript('getComputedStyle(document.querySelector("[data-saved-filters]")).display', 'none')
                ->type('#gov-saved-name', 'Ulasan Tasikmalaya')->press('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-items]', 'Ulasan Tasikmalaya')
                ->assertSeeIn('[data-saved-status]', 'Tampilan disimpan.');
            $this->assertDatabaseHas('government_dashboard_views', [
                'user_id' => $this->fixture['pemerintah']->id, 'name' => 'Ulasan Tasikmalaya',
                'year' => 2026, 'kabupaten' => '3278', 'kecamatan' => '32.78.01', 'desa' => '32.78.01.1004', 'kondisi' => 'unknown',
            ]);

            $browser->press('Simpan Tampilan')->type('#gov-saved-name', 'ulasan  tasikmalaya')
                ->press('[data-saved-form] [type=submit]')
                ->waitForTextIn('[data-saved-error]', 'Nama tampilan sudah digunakan.');
            $this->assertDatabaseCount('government_dashboard_views', 1);
        });
    }
}
