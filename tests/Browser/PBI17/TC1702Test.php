<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1702Test extends PBI17TestCase
{
    public function test_variasi_kapital_dan_spasi_nama_duplikat_ditolak(): void
    {
        $category = $this->createCategory();

        $this->watch(function (Browser $browser) use ($category) {
            $this->loginAdmin($browser);
            $this->followRoute($browser, 'admin.kategori-edukasi.create');

            foreach ([strtolower($this->label(self::CATEGORY)), '  '.$this->label(self::CATEGORY).'  '] as $name) {
                $this->submitCategory($browser, $name, 'Simpan Kategori')
                    ->waitFor('#nama-error')->assertSeeIn('#nama-error', 'Nama kategori sudah digunakan.');
                $this->assertSame(1, \App\Models\KategoriEdukasi::query()
                    ->where('nama_kunci', strtolower($this->label(self::CATEGORY)))->count());
            }

            $this->followRoute($browser, self::CATEGORY_LIST);
            $this->assertCategoryRow($browser, $category, 0);
            $this->assertCount(1, $browser->elements($this->row($category)));
            $this->assertDatabaseHas('kategori_edukasi', [
                'id' => $category->id,
                'nama' => $this->label(self::CATEGORY),
                'nama_kunci' => strtolower($this->label(self::CATEGORY)),
            ]);
        });
    }
}
