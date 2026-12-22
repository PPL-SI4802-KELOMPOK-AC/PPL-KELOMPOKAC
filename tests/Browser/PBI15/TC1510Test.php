<?php

namespace Tests\Browser\PBI15;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Support\ReviewBrowser;

final class TC1510Test extends PBI15TestCase
{
    public function test_tc_15_10_mobile_list_opens_assigned_ticket_without_overflow(): void
    {
        $ticket = 'PLTS-20261212-01ABCDEFGHJKMNPQRSTVWXYZ12';
        $id = $this->submission(self::CONTINUE);
        DB::table('pengajuan_plts')->where('id', $id)->update(['nomor_tiket' => $ticket]);
        $this->submission(self::REJECT, access: ['assigned' => false]);

        $this->browse(function (Browser $browser) use ($ticket, $id) {
            $cdp = new ChromeDevToolsDriver($browser->driver);
            try {
                $cdp->execute('Emulation.setDeviceMetricsOverride', [
                    'width' => 320, 'height' => 720, 'deviceScaleFactor' => 1, 'mobile' => true,
                ]);
                $browser->loginAs($this->fixture['staff'])->visit('/pemerintah/antrean-pemeriksaan')
                    ->waitFor('[data-drawer-open]')->click('[data-drawer-open]')
                    ->waitFor('#sidebar a[href$="/pemerintah/tindak-lanjut"]')->clickLink('Tindak lanjut')
                    ->assertSee('Daftar tindak lanjut')->assertSee($ticket)->assertSee('Layak')
                    ->assertDontSee('PLTS-UJI-2')->assertDontSee('Tidak layak')
                    ->assertScript('document.documentElement.scrollWidth <= 320', true)
                    ->clickLink('Lihat detail')->assertPathIs(self::PAGE.$id)
                    ->assertSee($ticket)->assertSeeIn('@status-pengajuan', 'Diajukan')
                    ->assertSelected('tindakan', 'diverifikasi')->assertSee('Simpan draf')
                    ->assertScript('document.documentElement.scrollWidth <= 320', true);

                if ($browser instanceof ReviewBrowser) {
                    $browser->explain('Perhatikan halaman detail pada lebar layar 320 piksel.', $this->resultPause());
                }
            } finally {
                $cdp->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
        $this->assertState($id, 'diajukan', 0);
    }
}
