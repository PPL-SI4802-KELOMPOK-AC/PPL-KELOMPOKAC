<?php

namespace Tests\Browser\PBI16;

use App\Models\Artikel;
use Laravel\Dusk\Browser;

class TC1605Test extends PBI16TestCase
{
    private const NEW_DRAFT = 'Perawatan Panel Surya';

    private const DENIED = 'Draf tidak dapat dihapus. Hanya draf yang belum pernah terbit dan masih tersedia yang bisa dihapus.';

    public function test_admin_menghapus_draf_baru_dan_artikel_pernah_terbit_tetap_ada(): void
    {
        $draft = $this->createArticle(attributes: ['judul' => $this->label(self::NEW_DRAFT)]);
        $withdrawn = $this->withdrawnArticle();

        $this->watch(function (Browser $browser) use ($draft, $withdrawn) {
            $this->loginAdmin($browser);
            $this->findOnPages($browser, 'a[aria-label="Edit '.$this->label(self::NEW_DRAFT).'"]');
            $browser->assertSee($this->label(self::NEW_DRAFT));
            $this->confirm($browser, 'button[aria-label="Hapus Draf '.$this->label(self::NEW_DRAFT).'"]', 'Hapus draf artikel ini?')
                ->waitForText('Draf artikel berhasil dihapus.')
                ->assertDontSee($this->label(self::NEW_DRAFT));
            $this->assertModelMissing($draft);

            $this->findOnPages($browser, 'a[aria-label="Edit '.$this->label(self::TITLE).'"]');
            $browser->assertSee($this->label(self::TITLE));
            $delete = 'button[aria-label="Hapus Draf '.$this->label(self::TITLE).'"]';
            if ($browser->element($delete)?->isDisplayed()) {
                $this->confirm($browser, $delete, 'Hapus draf artikel ini?')
                    ->waitForText(self::DENIED)->assertSee($this->label(self::TITLE));
            } else {
                $browser->assertMissing($delete);
            }

            $this->assertWithdrawnArticleRemains($withdrawn);
        });
    }

    public function test_http_admin_tidak_dapat_menghapus_artikel_pernah_terbit(): void
    {
        $withdrawn = $this->withdrawnArticle();

        $this->actingAs($this->admin)
            ->delete(route('admin.artikel.destroy', $withdrawn))
            ->assertRedirectToRoute('admin.artikel.index')
            ->assertSessionHas('notice', self::DENIED);

        $this->assertWithdrawnArticleRemains($withdrawn);
    }

    private function withdrawnArticle(): Artikel
    {
        return $this->createArticle(attributes: ['waktu_terbit_pertama' => now()->subDay()]);
    }

    private function assertWithdrawnArticleRemains(Artikel $article): void
    {
        $this->assertModelExists($article);
        $this->assertDatabaseHas('artikel', [
            'id' => $article->id,
            'status' => 'draft',
            'waktu_terbit' => null,
            'waktu_terbit_pertama' => $article->getRawOriginal('waktu_terbit_pertama'),
        ]);
    }
}
