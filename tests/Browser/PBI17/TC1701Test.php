<?php

namespace Tests\Browser\PBI17;

use App\Models\KategoriEdukasi;
use Laravel\Dusk\Browser;

class TC1701Test extends PBI17TestCase
{
    public function test_admin_membuat_kategori_yang_tersedia_di_editor(): void
    {
        $this->watch(function (Browser $browser) {
            $this->loginAdmin($browser);
            $this->followRoute($browser, 'admin.kategori-edukasi.create');
            $this->submitCategory($browser, $this->label(self::CATEGORY), 'Simpan Kategori')
                ->waitForText('Kategori edukasi berhasil ditambahkan.');

            $category = KategoriEdukasi::query()->where('nama', $this->label(self::CATEGORY))->sole();
            $this->assertCategoryRow($browser, $category, 0);
            $this->assertDatabaseHas('kategori_edukasi', [
                'id' => $category->id,
                'nama' => $this->label(self::CATEGORY),
                'nama_kunci' => strtolower($this->label(self::CATEGORY)),
            ]);
            $this->assertDatabaseMissing('artikel', ['kategori_id' => $category->id]);

            $this->openRoute($browser, 'admin.artikel.create')->waitFor('#kategori_id');
            $browser->select('kategori_id', (string) $category->id)->pause(2000)
                ->assertSelected('kategori_id', (string) $category->id);
            $this->assertSame($this->label(self::CATEGORY), $browser->element('#kategori_id option:checked')?->getText());
        });
    }
}
