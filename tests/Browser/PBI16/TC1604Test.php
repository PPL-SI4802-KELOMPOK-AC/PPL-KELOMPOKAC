<?php

namespace Tests\Browser\PBI16;

use Laravel\Dusk\Browser;

class TC1604Test extends PBI16TestCase
{
    public function test_admin_menarik_artikel_dari_publikasi(): void
    {
        $article = $this->createArticle(attributes: [
            'status' => 'terbit',
            'waktu_terbit' => now()->subDay(),
            'waktu_terbit_pertama' => now()->subDay(),
        ]);
        $firstPublishedAt = $article->getRawOriginal('waktu_terbit_pertama');

        $this->watch(function (Browser $browser) use ($article, $firstPublishedAt) {
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->findPublished($browser, self::TITLE);
            $browser->assertSee($this->label(self::TITLE));
            $this->filterCategory($browser);
            $browser->assertSee($this->label(self::TITLE));
            $this->readArticle($browser, $article);
            $browser->assertSeeIn(self::PUBLIC_CONTENT, self::REVISED);
            $oldUrl = $browser->driver->getCurrentURL();

            $this->logout($browser);
            $this->loginAdmin($browser);
            // The list provides the Edit action; withdrawal is in the editor.
            $this->edit($browser, $article);
            $path = route('admin.artikel.unpublish', $article, absolute: false);
            $this->confirm($browser, 'form[action$="'.$path.'"] button', 'Tarik artikel ini dari publikasi?')
                ->waitForText('Artikel berhasil ditarik dari publikasi.')->pause(2000);

            $this->assertDatabaseHas('artikel', [
                'id' => $article->id,
                'status' => 'draft',
                'waktu_terbit' => null,
                'waktu_terbit_pertama' => $firstPublishedAt,
            ]);

            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $browser->refresh()->pause(2000)->waitFor('#edukasi-title');
            foreach ($this->pages($browser) as $page) {
                $page->assertDontSee($this->label(self::TITLE));
            }
            $this->filterCategory($browser);
            $browser->refresh()->pause(2000)->waitFor('#edukasi-title')
                ->assertQueryStringHas('kategori', (string) $this->category->id)
                ->assertDontSee($this->label(self::TITLE));

            $this->open($browser, $oldUrl)
                ->assertPathIs(parse_url($oldUrl, PHP_URL_PATH))
                ->assertDontSee(self::REVISED);
            $this->actingAs($this->warga)->get($oldUrl)->assertNotFound()->assertDontSee(self::REVISED);
        });
    }
}
