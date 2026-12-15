<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0107Test */
class TC0107Test extends PBI01TestCase
{
    /** TC-17-07 | Pengecualian: akun Masyarakat mendapat HTTP 403. */
    public function test_tc_17_07_akses_masyarakat_ditolak(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1920, 1400)->loginAs($this->fixture['masyarakat'])->visit('/pemerintah/wilayah')
                ->waitForText('403')->assertSee('HANYA AKUN PEMERINTAH')->assertMissing('[data-region-manager]');
            $status = $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; fetch("/pemerintah/wilayah").then(r => done(r.status)).catch(() => done(0));');
            $this->assertSame(403, $status);
            $this->capture($browser, 'TC-17-07-masyarakat-403');
        });
        $this->assertDatabaseCount('wilayah', 2);
    }
}
