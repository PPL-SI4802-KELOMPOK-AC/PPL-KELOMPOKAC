<?php

namespace Tests\Browser\PBI24;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=KP2413Test */
class KP2413Test extends PBI24TestCase
{
    public function test_kp_24_13_tampilan_seluler_dan_keadaan_kosong(): void
    {
        DB::table('staff_profile_assignments')->delete();
        DB::table('staff_profile_permissions')->delete();
        DB::table('staff_access_profiles')->delete();
        $this->browse(function (Browser $b) {
            // Ukuran jendela Chrome di Windows bisa berbeda dari lebar halaman.
            $cdp = new ChromeDevToolsDriver($b->driver);
            try {
                $cdp->execute('Emulation.setDeviceMetricsOverride', [
                    'width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true,
                ]);
                $b->loginAs($this->fixture['admin'])->visit('/admin/hak-akses')
                    ->waitFor('.admin-empty')->assertSeeIn('.admin-empty', 'Belum ada profil hak akses.')
                    ->assertScript('window.innerWidth', 390)
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                    ->pause($this->stepPause())
                    ->waitFor('[data-drawer-open]')->click('[data-drawer-open]')
                    ->waitForAttributeIn('[data-drawer-open]', 'aria-expanded', 'true')
                    ->waitFor('#sidebar a[aria-current]')->pause($this->stepPause())
                    ->click('#sidebar [data-drawer-close]')
                    ->waitForAttributeIn('[data-drawer-open]', 'aria-expanded', 'false')
                    ->pause($this->stepPause())
                    ->clickLink('Tambah profil')->waitForText('Tambah profil hak akses')
                    ->assertScript('window.innerWidth', 390)
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
                $this->capture($b, 'KP-24-13-seluler-dan-kosong');
            } finally {
                $cdp->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }
}
