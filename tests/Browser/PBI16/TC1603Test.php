<?php

namespace Tests\Browser\PBI16;

use Laravel\Dusk\Browser;

class TC1603Test extends PBI16TestCase
{
    public function test_admin_menerbitkan_dan_warga_menemukan_artikel_lewat_filter(): void
    {
        $article = $this->createArticle();
        $this->createArticle('Artikel pembanding tanpa kategori.', [
            'judul' => $this->label('Energi Surya Tanpa Kategori'),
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
            $row = 'tr:has(a[aria-label="Edit '.$this->label(self::TITLE).'"])';
            $this->findOnPages($browser, $row);
            $browser->assertSeeIn($row.' [data-label="Status"]', 'Terbit');

            $article->refresh();
            $this->assertSame('terbit', $article->status);
            $this->assertNotNull($article->waktu_terbit);
            $this->assertNotNull($article->waktu_terbit_pertama);

            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->findPublished($browser, 'Energi Surya Tanpa Kategori');
            $browser->assertSee($this->label('Energi Surya Tanpa Kategori'));
            $this->filterCategory($browser);
            $browser->waitForText($this->label(self::TITLE))->assertDontSee($this->label('Energi Surya Tanpa Kategori'));
            $this->readArticle($browser, $article);
            $browser->assertSeeIn('#artikel-title', $this->label(self::TITLE))
                ->assertSeeIn(self::PUBLIC_CONTENT, self::REVISED);
        });
    }
}
