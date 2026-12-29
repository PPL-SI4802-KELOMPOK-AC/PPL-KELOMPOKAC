<?php

namespace Tests\Browser\PBI16;

use App\Models\Artikel;
use Laravel\Dusk\Browser;

class TC1601Test extends PBI16TestCase
{
    public function test_admin_menyimpan_dan_merevisi_draf(): void
    {
        $initial = 'Isi awal PBI 16: pengantar pemanfaatan sinar matahari.';

        $this->watch(function (Browser $browser) use ($initial) {
            $this->loginAdmin($browser);
            $this->openCreate($browser);
            $this->fillDraft($browser, $this->label(self::TITLE), $initial);
            $this->press($browser, 'Simpan Draf')->waitForText('Draf artikel berhasil disimpan.');

            $article = Artikel::query()->where('judul', $this->label(self::TITLE))->sole();
            $this->assertDatabaseHas('artikel', [
                'id' => $article->id,
                'isi' => $initial,
                'status' => 'draft',
                'kategori_id' => $this->category->id,
                'waktu_terbit' => null,
            ]);

            $this->adminList($browser);
            $this->preview($browser, $article);
            $browser->assertSeeIn(self::PREVIEW_CONTENT, $initial);
            $this->edit($browser, $article);
            $browser->type('isi', self::REVISED)->pause(2000);
            $this->press($browser, 'Simpan Perubahan')->waitForText('Perubahan artikel berhasil disimpan.');

            $this->adminList($browser);
            $this->preview($browser, $article);
            $browser->assertSeeIn('article header .admin-access', 'Draf')
                ->assertSeeIn(self::PREVIEW_CONTENT, self::REVISED)
                ->assertDontSeeIn(self::PREVIEW_CONTENT, $initial);
            $this->assertDatabaseHas('artikel', [
                'id' => $article->id,
                'isi' => self::REVISED,
                'status' => 'draft',
                'waktu_terbit' => null,
                'waktu_terbit_pertama' => null,
            ]);
        });
    }
}
