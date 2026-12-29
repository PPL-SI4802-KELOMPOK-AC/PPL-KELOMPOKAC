<?php

namespace Tests\Browser\PBI16;

use Laravel\Dusk\Browser;

class TC1602Test extends PBI16TestCase
{
    public function test_warga_tidak_bisa_membaca_draf(): void
    {
        $marker = $this->label('Penanda draf privat PBI 16.');
        $article = $this->createArticle($marker);
        $detail = route('edukasi.show', $article->slug);
        $preview = route('admin.artikel.preview', $article);

        $this->watch(function (Browser $browser) use ($marker, $detail, $preview) {
            $this->loginWarga($browser);
            $this->openEducation($browser);
            foreach ($this->pages($browser) as $page) {
                $page->assertDontSee($this->label(self::TITLE))->assertDontSee($marker);
            }

            $this->open($browser, $detail)
                ->assertPathIs(parse_url($detail, PHP_URL_PATH))
                ->assertDontSee($marker);
            $this->open($browser, $preview)
                ->assertPathIs(parse_url($preview, PHP_URL_PATH))
                ->assertDontSee($marker);

            $this->actingAs($this->warga)->get($detail)->assertNotFound()->assertDontSee($marker);
            $this->get($preview)->assertForbidden()->assertDontSee($marker);
        });
    }
}
