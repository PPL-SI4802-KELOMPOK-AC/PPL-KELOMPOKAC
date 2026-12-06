<?php

namespace Tests\Browser\PBI19;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

trait TC1907MemastikanIndikatorMenggunakanDataTerbaru
{
    public function test_tc_pbi1907_memastikan_indikator_menggunakan_data_terbaru(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '?year=2026');
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '2')
                ->press('Simpan Tampilan')->type('#gov-saved-name', 'Pantauan aktual')
                ->press('[data-saved-form] [type=submit]')->waitFor('[aria-label="Buka Pantauan aktual"]');

            $submission = DB::table('pengajuan_plts')->insertGetId([
                'wilayah_id' => $this->fixture['region'], 'status_terkini' => 'diajukan',
                'status_diperbarui_pada' => '2026-11-02 00:00:00',
            ]);
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $submission, 'jenis_tindakan' => 'pengajuan_baru',
                'status_baru' => 'diajukan', 'created_at' => '2026-11-02 00:00:00',
            ]);

            $browser->press('[aria-label="Buka Pantauan aktual"]')
                ->waitForTextIn('[data-gov-metric="submitted"]', '3')
                ->assertSelected('#dashboard-year', '2026')->assertSeeIn('[data-gov-chart-total]', '3')
                ->assertSeeIn('[data-gov-follow="waiting"]', '2');
        });
    }
}
