<?php

namespace Tests\Browser\PBI06;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI09\PBI09DuskSupport;
use Tests\DuskTestCase;

class PBI06Test extends DuskTestCase
{
    use PBI09DuskSupport;

    protected function driver(): RemoteWebDriver
    {
        $options = new ChromeOptions;
        if ($binary = getenv('PBI06_CHROME_BINARY')) {
            $options->setBinary($binary);
        }
        $options->addArguments(['--window-size=1440,1000', '--disable-dev-shm-usage']);
        if (! $this->hasHeadlessDisabled()) {
            $options->addArguments(['--headless=new']);
        }

        return RemoteWebDriver::create('http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options));
    }

    private function openForm(Browser $browser): Browser
    {
        $user = new User;
        $user->name = 'Penguji Lokasi';
        $user->email = 'lokasi@example.test';
        $user->password = bcrypt('password-lokasi');
        $user->role = 'masyarakat';
        $user->is_active = true;
        $user->save();

        $browser->driver->manage()->deleteAllCookies();

        $browser->visit($this->appUrl('/pengajuan/lokasi'))->waitFor('#email');
        $browser->type('email', $user->email)->type('password', 'password-lokasi');
        return $browser->press('Masuk')->waitFor('select#kabupaten:enabled');
    }

    private function selectVillage(Browser $browser): Browser
    {
        return $browser->select('#kabupaten', '3205')->waitFor('select#kecamatan:enabled')
            ->select('#kecamatan', 'Cikelet')->waitFor('select#desa:enabled')
            ->select('#desa', '32.05.30.2010');
    }

    private function fillForm(Browser $browser): Browser
    {
        return $this->selectVillage($this->openForm($browser))->type('#alamat', 'Kampung Uji');
    }

    public function test_pbi06_tc01_validasi_lokasi_wajib(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openForm($browser)->assertDisabled('[data-location-next]');
            $this->selectVillage($browser)->assertDisabled('[data-location-next]');
            $browser->type('#alamat', 'Kampung Uji')->assertEnabled('[data-location-next]');
        });
    }

    public function test_pbi06_tc02_simpan_dan_ubah_draft(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillForm($browser)->press('Simpan draft')->waitForText('Draft lokasi berhasil disimpan.');
            $id = $browser->value('[name=draft_id]');
            $browser->refresh()->waitFor('#alamat');
            $browser->assertInputValue('#alamat', 'Kampung Uji')
                ->assertInputValue('#latitude', '')
                ->assertInputValue('#longitude', '');
            $browser->type('#alamat', 'Alamat Revisi')->press('Simpan draft');
            $browser->waitForText('Draft lokasi berhasil disimpan.');
            $browser->refresh()->waitFor('#alamat');
            $browser->assertInputValue('#alamat', 'Alamat Revisi')->assertInputValue('[name=draft_id]', $id);
        });
    }

    public function test_pbi06_tc03_simpan_dan_hapus_titik(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillForm($browser)->waitFor('[data-location-center]:enabled');
            $browser->click('[data-location-center]')->waitFor('.location-point-icon');
            $browser->type('#latitude', '-7,5812')->type('#longitude', '107,6984');
            $browser->press('Simpan draft')->waitForText('Draft lokasi berhasil disimpan.');
            $browser->refresh()->waitFor('.location-point-icon');
            $this->assertEquals(-7.5812, $browser->value('#latitude'));
            $this->assertEquals(107.6984, $browser->value('#longitude'));
            $browser->click('[data-location-clear]')->press('Simpan draft');
            $browser->waitForText('Draft lokasi berhasil disimpan.');
            $browser->refresh()->waitFor('#latitude');
            $browser->assertInputValue('#latitude', '')->assertInputValue('#longitude', '');
        });
    }

    public function test_pbi06_tc04_lanjut_bukti_dan_kembali(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillForm($browser)->click('[data-location-next]')->waitFor('[data-evidence-upload]');
            $browser->assertPathIs('/pengajuan/lokasi/bukti');
            $browser->clickLink('Kembali ke data lokasi')->waitFor('#alamat');
            $browser->assertInputValue('#alamat', 'Kampung Uji')->assertSelected('#desa', '32.05.30.2010');
        });
    }

    public function test_pbi06_tc05_coba_ulang_daftar_wilayah(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillForm($browser);
            $browser->script(<<<'JS'
                const fetchAsli = window.fetch;
                window.fetch = function (...args) {
                    if (String(args[0]).includes('/administrasi')) {
                        window.fetch = fetchAsli;
                        return Promise.resolve(new Response(null, {status: 503}));
                    }
                    return fetchAsli.apply(this, args);
                };
                JS);
            $browser->select('#kabupaten', '3201')->waitFor('[data-administration-retry]');
            $browser->assertSelected('#desa', '');
            $browser->click('[data-administration-retry]')->waitFor('select#kecamatan:enabled');
        });
    }

    public function test_pbi06_tc06_peta_dasar_gagal(): void
    {
        $this->browse(function (Browser $browser) {
            // URL tile pada server uji lokal mengembalikan 404.
            $this->openForm($browser)->waitForText('peta dasar gagal dimuat');
            $this->selectVillage($browser)->type('#alamat', 'Kampung Uji');
            $browser->assertInputValue('#latitude', '')->assertEnabled('[data-location-next]');
        });
    }

    public function test_pbi06_tc07_form_layar_kecil(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillForm($browser);
            foreach ([390, 320] as $width) {
                $browser->resize($width, 900);
                $browser->assertVisible('button[value=save]')
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
            }
        });
    }
}
