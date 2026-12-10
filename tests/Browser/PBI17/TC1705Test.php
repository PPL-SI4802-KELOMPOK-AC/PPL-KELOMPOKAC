<?php

namespace Tests\Browser\PBI17;

use Laravel\Dusk\Browser;

class TC1705Test extends PBI17TestCase
{
    public function test_kategori_yang_dipakai_draf_atau_artikel_terbit_tidak_bisa_dihapus(): void
    {
        $draftCategory = $this->createCategory();
        $publishedCategory = $this->createCategory('Tips Hemat Energi');

        $this->watch(function (Browser $browser) use ($draftCategory, $publishedCategory) {
            $this->loginAdmin($browser);

            foreach ([[$draftCategory, false], [$publishedCategory, true]] as [$category, $published]) {
                // Keep the list open while the fixture attaches an article.
                // The visible button now submits a stale delete request.
                $this->assertCategoryRow($browser, $category, 0);
                $article = $this->createArticle(
                    $category,
                    $published ? 'Tips Menghemat Listrik' : 'Draf Perawatan Panel',
                    $published,
                );
                $delete = $this->deleteButton($category);
                $this->confirm($browser, $delete, 'Hapus kategori ini?')
                    ->waitForText(self::IN_USE)->assertNotPresent($delete);

                $this->assertCategoryRow($browser, $category, 1);
                $this->assertModelExists($category);
                $this->assertDatabaseHas('artikel', [
                    'id' => $article->id,
                    'kategori_id' => $category->id,
                    'status' => $published ? 'terbit' : 'draft',
                ]);
            }
        });
    }
}
