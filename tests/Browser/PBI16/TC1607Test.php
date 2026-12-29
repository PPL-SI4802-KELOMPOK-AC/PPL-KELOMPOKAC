<?php

namespace Tests\Browser\PBI16;

use App\Models\Artikel;
use Laravel\Dusk\Browser;

class TC1607Test extends PBI16TestCase
{
    public function test_konten_html_tidak_menghasilkan_elemen_script(): void
    {
        $marker = $this->label('Penanda HTML PBI 16.');
        $input = '<p>'.$marker.'</p><script></script>';

        $this->watch(function (Browser $browser) use ($marker, $input) {
            $this->loginAdmin($browser);
            $this->openCreate($browser);
            $this->fillDraft($browser, $this->label(self::TITLE), $input);
            $browser->assertInputValue('isi', $input);
            $this->press($browser, 'Simpan Draf')->waitFor('.notice[role="status"], .form-alert[role="alert"]');

            if ($browser->element('#isi-error')?->isDisplayed()) {
                $browser->assertSeeIn('.form-alert', 'Draf belum disimpan.')
                    ->assertPresent('#isi-error');
                $this->assertNotSame('', trim($browser->text('#isi-error')));
                $this->assertSame(0, Artikel::query()->where('penulis_id', $this->admin->id)->count());

                return;
            }

            $browser->assertSeeIn('.notice', 'Draf artikel berhasil disimpan.');
            $article = Artikel::query()->where('judul', $this->label(self::TITLE))->sole();
            $this->assertStringContainsString($marker, $article->isi);

            $this->adminList($browser);
            $this->preview($browser, $article);
            $browser->assertSeeIn(self::PREVIEW_CONTENT, $marker);
            $previewHasScript = $browser->element('article[aria-labelledby="artikel-preview-title"] script') !== null;

            $this->edit($browser, $article);
            $this->publish($browser, $article);
            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->readArticle($browser, $article);
            $browser->assertSeeIn(self::PUBLIC_CONTENT, $marker)
                ->assertNotPresent('article[aria-labelledby="artikel-title"] script');
            $this->assertFalse($previewHasScript, 'Elemen script muncul di DOM konten pratinjau Admin.');
        });
    }
}
