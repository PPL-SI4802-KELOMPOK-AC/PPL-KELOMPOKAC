<?php

namespace Tests\Browser\PBI16;

use App\Models\Artikel;
use Laravel\Dusk\Browser;

class TC1606Test extends PBI16TestCase
{
    public function test_judul_kosong_ditolak_dan_slug_tetap_unik(): void
    {
        $content = 'Percobaan penyimpanan judul dan slug PBI 16.';

        $this->watch(function (Browser $browser) use ($content) {
            $this->loginAdmin($browser);
            $this->openCreate($browser);
            $this->fillDraft($browser, '', $content);
            $this->press($browser, 'Simpan Draf')
                ->assertPathIs(route('admin.artikel.create', absolute: false));
            $browser->waitUntil(
                'document.querySelector("#judul").validity.valueMissing && document.querySelector("#judul").validationMessage.length > 0'
            )->assertFocused('#judul');
            $this->assertDatabaseCount('artikel', 0);

            $this->actingAs($this->admin)
                ->from(route('admin.artikel.create'))
                ->post(route('admin.artikel.store'), [
                    'judul' => '',
                    'ringkasan' => self::SUMMARY,
                    'isi' => $content,
                    'kategori_id' => $this->category->id,
                ])
                ->assertRedirectToRoute('admin.artikel.create')
                ->assertSessionHasErrors(['judul' => 'Judul artikel wajib diisi.']);
            $this->assertDatabaseCount('artikel', 0);

            $original = $this->createArticle(attributes: ['slug' => 'pengenalan-plts']);
            $this->fillDraft($browser, self::TITLE, $content);
            $this->press($browser, 'Simpan Draf')->waitForText('Slug sudah digunakan.')
                ->assertSeeIn('#slug-error', 'Slug sudah digunakan.');

            $this->assertSame('pengenalan-plts', $original->refresh()->slug);
            $this->assertSame(1, Artikel::query()->where('slug', 'pengenalan-plts')->count());
            $this->assertDatabaseMissing('artikel', ['isi' => $content]);
        });
    }
}
