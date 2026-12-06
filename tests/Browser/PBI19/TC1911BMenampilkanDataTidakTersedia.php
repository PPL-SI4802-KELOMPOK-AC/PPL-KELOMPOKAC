<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1911BMenampilkanDataTidakTersedia
{
    public function test_tc_pbi1911b_menampilkan_data_tidak_tersedia(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->assertSeeIn('[data-gov-metric="submitted"]', '3')
                ->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia')
                ->assertSeeIn('[data-gov-metric="completed_plts"]', 'Belum tersedia');
            $metrics = $this->dashboardData($browser)['metrics'];
            $this->assertNull($metrics['served_kk']);
            $this->assertNull($metrics['completed_plts']);
        });
    }
}
