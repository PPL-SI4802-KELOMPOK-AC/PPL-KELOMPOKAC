<?php

namespace Tests\Browser\PBI08;

use Laravel\Dusk\Browser;

trait SignsInForSubmission
{
    private function signIn(Browser $browser, string $email, string $password): Browser
    {
        return $browser->visit('http://127.0.0.1:8000/login')
            ->type('email', $email)
            ->type('password', $password)
            ->press('Masuk');
    }

    private function openReview(Browser $browser, string $email, string $password): Browser
    {
        return $this->signIn($browser, $email, $password)
            ->visit('http://127.0.0.1:8000/pengajuan/lokasi/ringkasan');
    }

    private function openCompleteReview(Browser $browser, string $email, string $password): Browser
    {
        return $this->openReview($browser, $email, $password)
            ->assertPathIs('/pengajuan/lokasi/ringkasan')
            ->assertSee('Periksa sebelum mengirim')
            ->assertSee('Draft tersimpan')
            ->assertSee('Awassagara')
            ->assertSee('Cikelet / Kabupaten Garut');
    }

    private function assertIncompleteReview(string $email, string $password, callable $assertPage): void
    {
        $this->browse(function (Browser $browser) use ($email, $password, $assertPage) {
            $this->openReview($browser, $email, $password);
            $assertPage($browser);
            $browser->assertSee('Pengajuan belum lengkap:');
        });
    }
}
