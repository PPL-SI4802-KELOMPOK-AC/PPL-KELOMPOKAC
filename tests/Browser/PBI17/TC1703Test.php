<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1703Test extends PBI17TestCase
{
    public function test_admin_menghitung_semua_artikel_dan_warga_hanya_melihat_terbit(): void
    {
        $category = $this->createCategory();
        $other = $this->createCategory('Tips Hemat Energi');
        $this->createArticle($category, published: true);
        $this->createArticle($category, 'Draf Perawatan Panel');
        $this->createArticle($other, 'Tips Menghemat Listrik', published: true);

        $this->watch(function (Browser $browser) use ($category) {
            $this->loginAdmin($browser);
            $this->assertCategoryRow($browser, $category, 2);
            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->findPublished($browser, 'Tips Menghemat Listrik');
            $browser->assertSee($this->label('Tips Menghemat Listrik'));
            $this->filterCategory($browser, $category);
            $browser->waitForText($this->label(self::TITLE))
                ->assertDontSee($this->label('Draf Perawatan Panel'))
                ->assertDontSee($this->label('Tips Menghemat Listrik'));
            $this->assertCount(1, $browser->elements('section[aria-labelledby="edukasi-title"] > article'));
        });
    }
}
