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
            $this->submitCategory($browser, self::CATEGORY, 'Simpan Kategori')
                ->waitForText('Kategori edukasi berhasil ditambahkan.');

            $category = KategoriEdukasi::query()->where('nama', self::CATEGORY)->sole();
            $this->assertCategoryRow($browser, $category, 0);
            $this->assertDatabaseHas('kategori_edukasi', [
                'id' => $category->id,
                'nama' => self::CATEGORY,
                'nama_kunci' => 'dasar plts',
            ]);
            $this->assertDatabaseCount('artikel', 0);

            $this->openRoute($browser, 'admin.artikel.create')->waitFor('#kategori_id');
            $browser->select('kategori_id', (string) $category->id)->pause(2000)
                ->assertSelected('kategori_id', (string) $category->id);
            $this->assertSame(self::CATEGORY, $browser->element('#kategori_id option:checked')?->getText());
        });
    }
}
