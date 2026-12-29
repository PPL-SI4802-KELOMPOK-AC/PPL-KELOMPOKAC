<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1706Test extends PBI17TestCase
{
    public function test_kategori_kosong_hilang_dari_daftar_dan_editor(): void
    {
        $category = $this->createCategory('Tips Hemat Energi');
        $this->createCategory();

        $this->watch(function (Browser $browser) use ($category) {
            $this->loginAdmin($browser);
            $this->assertCategoryRow($browser, $category, 0);
            $this->confirm($browser, $this->deleteButton($category), 'Hapus kategori ini?')
                ->waitForText('Kategori edukasi berhasil dihapus.')
                ->assertNotPresent($this->row($category))
                ->assertDontSee($category->nama);
            $this->assertModelMissing($category);

            $this->openRoute($browser, 'admin.artikel.create')->waitFor('#kategori_id')
                ->assertNotPresent('#kategori_id option[value="'.$category->id.'"]')
                ->assertDontSeeIn('#kategori_id', $category->nama)
                ->assertSeeIn('#kategori_id', $this->label(self::CATEGORY));
        });
    }
}
