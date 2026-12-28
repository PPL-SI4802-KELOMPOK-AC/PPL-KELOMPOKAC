<?php

namespace Tests\Browser\PBI01;

use Closure;
use Laravel\Dusk\Browser;
use Tests\Browser\RunsRegionBrowser;
use Tests\DuskTestCase;
use Tests\Support\StaffAccessFixture;

abstract class PBI01TestCase extends DuskTestCase
{
    use ManagesRegionFixture;
    use RunsRegionBrowser;
    use StaffAccessFixture;

    protected array $fixture;

    private const SERVER_PREFIX = 'pbi01';

    protected const SERVER_ROUTER = __DIR__.'/../../../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';

    private const CAPTURE_PAUSE = 750;

    protected function openManager(Browser $browser): void
    {
        $browser->resize(1920, 1400)->loginAs($this->fixture['petugas']);
        $browser->visit('/pemerintah/wilayah')->waitForTextIn('[data-list-status]', '2 wilayah ditemukan');
        $browser->assertSee('Kelola data wilayah')->assertSee('Petugas ESDM Uji');
        $browser->pause($this->stepPause());
    }

    protected function fillForm(Browser $browser): void
    {
        foreach ($this->regionPayload() as $name => $value) {
            if ($name === 'kondisi_listrik') {
                $browser->select($name, $value);
            } else {
                $browser->typeSlowly($name, (string) $value, $this->typingPause());
            }
            $browser->pause($this->stepPause());
        }
    }

    protected function typingPause(): int
    {
        return min(100, intdiv($this->stepPause(), 40));
    }

    protected function row(string $fixture): string
    {
        return '[data-rows] tr[data-id="'.$this->fixture[$fixture]->id.'"]';
    }

    protected function capture(Browser $browser, string $name): void
    {
        $browser->script('window.scrollTo(0, 0);');
        $this->captureRegion($browser, $name);
    }

    protected function assertFormRejected(array $errors, string $screenshot, Closure $edit): void
    {
        $this->browse(function (Browser $browser) use ($errors, $screenshot, $edit) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $edit($browser);
            $browser->click('[data-save]');
            foreach ($errors as $field => $message) {
                $browser->waitForTextIn('#error-'.$field, $message);
                $browser->assertAttribute('#'.$field, 'aria-invalid', 'true');
            }
            $this->capture($browser, $screenshot);
            $browser->click('[data-cancel]')->waitForDialog();
            $browser->pause($this->stepPause())->acceptDialog();
        });
        $this->assertDatabaseCount('wilayah', 2);
    }

    protected function openDeleteDialog(Browser $browser): void
    {
        $browser->click('button[aria-label="Hapus Desa Uji Hapus"]')->waitForDialog();
        $browser->assertDialogOpened('Hapus wilayah “Desa Uji Hapus”? Tindakan ini tidak dapat dibatalkan.')
            ->pause($this->stepPause());
    }
}
