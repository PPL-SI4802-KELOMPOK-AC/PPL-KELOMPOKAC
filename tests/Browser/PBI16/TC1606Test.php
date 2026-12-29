<?php

namespace Tests\Browser\PBI16;

use App\Models\Artikel;
use Laravel\Dusk\Browser;

class TC1606Test extends PBI16TestCase
{
    public function test_judul_kosong_ditolak_dan_slug_tetap_unik(): void
    {
        $content = $this->label('Percobaan penyimpanan judul dan slug PBI 16.');

        $this->watch(function (Browser $browser) use ($content) {
            $this->loginAdmin($browser);
            $this->openCreate($browser);
            $this->fillDraft($browser, '', $content);
            $this->press($browser, 'Simpan Draf')
                ->assertPathIs(route('admin.artikel.create', absolute: false));
            $browser->waitUntil(
                'document.querySelector("#judul").validity.valueMissing && document.querySelector("#judul").validationMessage.length > 0'
            )->assertFocused('#judul');
            $this->assertSame(0, Artikel::query()->where('penulis_id', $this->admin->id)->count());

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
            $this->assertSame(0, Artikel::query()->where('penulis_id', $this->admin->id)->count());

            $slug = \Illuminate\Support\Str::slug($this->label(self::TITLE));
            $original = $this->createArticle(attributes: ['slug' => $slug]);
            $this->fillDraft($browser, $this->label(self::TITLE), $content);
            $this->press($browser, 'Simpan Draf')->waitForText('Slug sudah digunakan.')
                ->assertSeeIn('#slug-error', 'Slug sudah digunakan.');

            $this->assertSame($slug, $original->refresh()->slug);
            $this->assertSame(1, Artikel::query()->where('slug', $slug)->count());
            $this->assertDatabaseMissing('artikel', ['isi' => $content]);
        });
    }
}
