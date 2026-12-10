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

            foreach (['dasar plts', '  Dasar PLTS  '] as $name) {
                $this->submitCategory($browser, $name, 'Simpan Kategori')
                    ->waitFor('#nama-error')->assertSeeIn('#nama-error', 'Nama kategori sudah digunakan.');
                $this->assertDatabaseCount('kategori_edukasi', 1);
            }

            $this->followRoute($browser, self::CATEGORY_LIST);
            $this->assertCategoryRow($browser, $category, 0);
            $this->assertCount(1, $browser->elements('tbody tr'));
            $this->assertDatabaseHas('kategori_edukasi', [
                'id' => $category->id,
                'nama' => self::CATEGORY,
                'nama_kunci' => 'dasar plts',
            ]);
        });
    }
}
