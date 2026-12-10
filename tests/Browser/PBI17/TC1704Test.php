<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1704Test extends PBI17TestCase
{
    public function test_nama_baru_tampil_dan_artikel_tetap_terhubung(): void
    {
        $category = $this->createCategory();
        $article = $this->createArticle($category, published: true);
        $newName = 'Panduan Dasar PLTS';

        $this->watch(function (Browser $browser) use ($category, $article, $newName) {
            $this->loginAdmin($browser);
            $this->followRoute($browser, 'admin.kategori-edukasi.edit', $category)
                ->waitFor('#nama')->assertInputValue('nama', self::CATEGORY);
            $this->submitCategory($browser, $newName, 'Simpan Perubahan')
                ->waitForText('Kategori edukasi berhasil diperbarui.');

            $this->assertDatabaseHas('kategori_edukasi', [
                'id' => $category->id,
                'nama' => $newName,
                'nama_kunci' => 'panduan dasar plts',
            ]);
            $this->assertDatabaseMissing('kategori_edukasi', ['nama' => self::CATEGORY]);
            $this->assertDatabaseHas('artikel', ['id' => $article->id, 'kategori_id' => $category->id]);
            $this->assertCategoryRow($browser, $category->refresh(), 1);

            $this->logout($browser);
            $this->loginWarga($browser);
            $this->openEducation($browser);
            $this->filterCategory($browser, $category);
            $browser->waitForText(self::TITLE);
            $this->followRoute($browser, 'edukasi.show', $article->slug)
                ->waitFor('#artikel-title')->assertSeeIn('article header', 'Kategori '.$newName);
        });
    }
}
