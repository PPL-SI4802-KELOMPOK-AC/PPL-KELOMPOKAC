<?php

namespace Tests\Browser\PBI17;

use App\Models\User;
use Laravel\Dusk\Browser;

trait EducationNavigation
{
    protected function open(Browser $browser, string $url): Browser
    {
        return $browser->visit($url)->pause(self::STEP_DELAY);
    }

    protected function loginAdmin(Browser $browser, ?User $admin = null, ?string $origin = null): void
    {
        $admin ??= $this->admin;
        $path = route(self::CATEGORY_LIST, absolute: false);
        $this->open($browser, ($origin ?? $this->baseUrl()).$path)
            ->waitForLocation(route('login', absolute: false));
        $this->submitLogin($browser, $admin, self::CATEGORY_LIST);
        $browser->waitFor('#kategori-edukasi-list-title')->assertSee($admin->name);
    }

    protected function loginWarga(Browser $browser): void
    {
        $this->open($browser, route('login'));
        $this->submitLogin($browser, $this->warga, 'wilayah.map');
        $browser->assertSee($this->warga->name);
    }

    private function submitLogin(Browser $browser, User $user, string $destination): void
    {
        $browser->waitFor('#email')
            ->type('email', $user->email)
            ->type('password', self::PASSWORD)
            ->pause(self::STEP_DELAY);
        $this->press($browser, 'Masuk')
            ->waitForLocation(route($destination, absolute: false))
            ->pause(self::STEP_DELAY);
    }

    protected function logout(Browser $browser): void
    {
        $browser->pause(self::STEP_DELAY)
            ->click('form[action$="/logout"] button')
            ->waitForLocation(route('login', absolute: false))
            ->pause(self::STEP_DELAY);
    }

    protected function follow(Browser $browser, string $selector, string $destination): Browser
    {
        return $browser->waitFor($selector)->pause(self::STEP_DELAY)
            ->click($selector)->waitForLocation($destination)->pause(self::STEP_DELAY);
    }

    protected function press(Browser $browser, string $button): Browser
    {
        return $browser->pause(self::STEP_DELAY)->press($button)->pause(self::STEP_DELAY);
    }

    protected function confirm(Browser $browser, string $selector, string $dialog): Browser
    {
        return $browser->waitFor($selector)->pause(self::STEP_DELAY)
            ->click($selector)->waitForDialog()->pause(self::STEP_DELAY)
            ->assertDialogOpened($dialog)->acceptDialog()->pause(self::STEP_DELAY);
    }

    protected function openRoute(Browser $browser, string $route, mixed $parameters = []): Browser
    {
        $path = route($route, $parameters, absolute: false);

        return $this->open($browser, $path)->waitForLocation($path);
    }

    protected function followRoute(Browser $browser, string $route, mixed $parameters = []): Browser
    {
        $path = route($route, $parameters, absolute: false);

        return $this->follow($browser, 'a[href$="'.$path.'"]', $path);
    }
}
