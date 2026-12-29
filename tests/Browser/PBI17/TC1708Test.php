<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1708Test extends PBI17TestCase
{
    public function test_filter_kategori_yang_hanya_berisi_draf_menampilkan_pesan_kosong(): void
    {
        $category = $this->createCategory();
        $other = $this->createCategory('Tips Hemat Energi');
        $this->createArticle($category, 'Draf Pengenalan PLTS');
        $this->createArticle($other, 'Tips Menghemat Listrik', published: true);

        $this->watch(function (Browser $browser) use ($category) {
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->findPublished($browser, 'Tips Menghemat Listrik');
            $browser->assertSee($this->label('Tips Menghemat Listrik'));
            $this->filterCategory($browser, $category);
            $browser->waitForText('Belum ada artikel terbit dalam kategori ini.')
                ->assertDontSee($this->label('Draf Pengenalan PLTS'))
                ->assertDontSee($this->label('Tips Menghemat Listrik'))
                ->assertNotPresent('section[aria-labelledby="edukasi-title"] > article');
        });
    }
}
