<?php

namespace Tests\Browser\PBI16;

use Laravel\Dusk\Browser;

class TC1603Test extends PBI16TestCase
{
    public function test_admin_menerbitkan_dan_warga_menemukan_artikel_lewat_filter(): void
    {
        $article = $this->createArticle();
        $this->createArticle('Artikel pembanding tanpa kategori.', [
            'judul' => 'Energi Surya Tanpa Kategori',
            'kategori_id' => null,
            'status' => 'terbit',
            'waktu_terbit' => now(),
            'waktu_terbit_pertama' => now(),
        ]);

        $this->watch(function (Browser $browser) use ($article) {
            $this->loginAdmin($browser);
            $this->edit($browser, $article);
            $this->publish($browser, $article);
            $this->adminList($browser);
            $row = 'tr:has(a[aria-label="Edit '.self::TITLE.'"])';
            $browser->assertSeeIn($row.' [data-label="Status"]', 'Terbit');

            $article->refresh();
            $this->assertSame('terbit', $article->status);
            $this->assertNotNull($article->waktu_terbit);
            $this->assertNotNull($article->waktu_terbit_pertama);

            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $browser->assertSee('Energi Surya Tanpa Kategori');
            $this->filterCategory($browser);
            $browser->waitForText(self::TITLE)->assertDontSee('Energi Surya Tanpa Kategori');
            $this->readArticle($browser, $article);
            $browser->assertSeeIn('#artikel-title', self::TITLE)
                ->assertSeeIn(self::PUBLIC_CONTENT, self::REVISED);
        });
    }
}
