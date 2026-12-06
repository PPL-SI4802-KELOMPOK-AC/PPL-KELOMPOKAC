<?php

namespace Tests\Browser\PBI19;

use Laravel\Dusk\Browser;

trait TC1901MelihatDashboard
{
    public function test_tc_pbi1901_melihat_dashboard(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->logout()->visit('/login')->type('email', 'pemerintah@pbi19.example.test')
                ->type('password', 'password-khusus-uji')->press('Masuk')->waitForLocation('/pemerintah/dashboard', 15);
            $this->ready($browser);
            $browser->assertScript('Boolean(document.querySelector(\'script[type="module"][src*="/build/assets/"]\'))', true)
                ->assertScript('Boolean(document.querySelector(\'script[src*="/@vite/client"]\'))', false)
                ->assertPresent('#sidebar')->assertSee('Petugas ESDM Uji')
                ->assertSeeIn('[data-gov-metric="submitted"]', '3')
                ->assertSeeIn('[data-gov-metric="mapped"]', '2')
                ->assertSeeIn('[data-gov-metric="served_kk"]', 'Belum tersedia')
                ->assertSeeIn('[data-gov-metric="completed_plts"]', 'Belum tersedia')
                ->assertCount('.gov-bar', 6)->assertCount('[data-gov-status-rows] tr', 6)
                ->assertAttribute('#sidebar a[aria-current]', 'href', url('/pemerintah/dashboard'));
            $data = $this->dashboardData($browser);
            $this->assertSame(3, array_sum(array_column($data['statuses'], 'count')));
            $this->assertSame(40, $data['metrics']['target_kk']);
            $this->assertSame(1, $data['follow_up']['unlocated']);
            $browser->mouseover('.gov-bar')->assertSeeIn('[data-gov-chart-focus]', 'Diajukan: 1 pengajuan');
            $this->capture($browser, 'TC-19-01-dashboard-desktop');
        });
    }
}
