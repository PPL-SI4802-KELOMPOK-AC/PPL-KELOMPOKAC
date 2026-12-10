<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;

class TC1707Test extends PBI17TestCase
{
    public static function writeOrders(): array
    {
        return [
            'penetapan lebih dulu' => ['assign', 'delete'],
            'penghapusan lebih dulu' => ['delete', 'assign'],
        ];
    }

    #[DataProvider('writeOrders')]
    public function test_dua_admin_menghapus_dan_menetapkan_kategori_bersamaan(string $first, string $second): void
    {
        $category = $this->createCategory();
        $article = $this->createArticle();
        $editor = $this->createUser('Admin Editor', 'admin');
        $editorOrigin = $this->startServer();

        $this->browse(function (Browser $deleting, Browser $editing) use ($category, $article, $editor, $editorOrigin, $first, $second) {
            try {
                $this->loginAdmin($deleting);
                $this->assertCategoryRow($deleting, $category, 0);

                $this->loginAdmin($editing, $editor, $editorOrigin);
                $editPath = route('admin.artikel.edit', $article, absolute: false);
                $this->open($editing, $editorOrigin.$editPath)->waitFor('#kategori_id');
                $editing->select('kategori_id', (string) $category->id)->pause(2000)
                    ->assertSelected('kategori_id', (string) $category->id);

                $this->confirm($deleting, $this->deleteButton($category), 'Hapus kategori ini?');
                $this->press($editing, 'Simpan Perubahan');

                $deleting->waitUsing(10, 50, fn () => is_file($this->runtime.'/delete.ready')
                    && is_file($this->runtime.'/assign.ready'), 'Kedua request belum mencapai operasi tulis.');
                $this->assertModelExists($category);
                $this->assertNull($article->fresh()->kategori_id);

                touch($this->runtime.'/'.$first.'.release');
                if ($first === 'assign') {
                    $editing->waitForText('Perubahan artikel berhasil disimpan.')->pause(2000);
                } else {
                    $deleting->waitForText('Kategori edukasi berhasil dihapus.')->pause(2000);
                }

                touch($this->runtime.'/'.$second.'.release');
                if ($first === 'assign') {
                    $deleting->waitForText(self::IN_USE)->pause(2000);
                    $this->assertCategoryRow($deleting, $category, 1);
                    $this->assertModelExists($category);
                    $this->assertDatabaseHas('artikel', ['id' => $article->id, 'kategori_id' => $category->id]);
                } else {
                    $editing->waitFor('#kategori-id-error')->pause(2000)
                        ->assertSeeIn('#kategori-id-error', 'Kategori yang dipilih sudah tidak tersedia.');
                    $deleting->assertNotPresent($this->row($category));
                    $this->assertModelMissing($category);
                    $this->assertDatabaseHas('artikel', ['id' => $article->id, 'kategori_id' => null]);
                }
            } finally {
                touch($this->runtime.'/delete.release');
                touch($this->runtime.'/assign.release');
                $deleting->pause(3000);
            }
        });
    }

    protected function serverRouter(): string
    {
        return __DIR__.'/category-race-router.php';
    }

    protected function pageLoadStrategy(): string
    {
        return 'none';
    }
}
