<?php

namespace Tests\Browser\PBI17;

use App\Models\Artikel;
use App\Models\KategoriEdukasi;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;

trait ManagesCategoryFixture
{
    protected function createCategory(string $name = self::CATEGORY): KategoriEdukasi
    {
        $this->actingAs($this->admin)
            ->post(route('admin.kategori-edukasi.store'), ['nama' => $name])
            ->assertRedirectToRoute(self::CATEGORY_LIST)
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return KategoriEdukasi::query()->where('nama', $name)->sole();
    }

    protected function createArticle(
        ?KategoriEdukasi $category = null,
        string $title = self::TITLE,
        bool $published = false,
    ): Artikel {
        return Artikel::query()->forceCreate([
            'judul' => $title,
            'slug' => Str::slug($title),
            'ringkasan' => 'Ringkasan artikel uji PBI 17.',
            'isi' => 'Materi edukasi energi surya untuk warga.',
            'penulis_id' => $this->admin->id,
            'kategori_id' => $category?->id,
            'status' => $published ? 'terbit' : 'draft',
            'waktu_terbit' => $published ? now() : null,
            'waktu_terbit_pertama' => $published ? now() : null,
        ]);
    }

    protected function createUser(string $name, string $role): User
    {
        return User::query()->forceCreate([
            'name' => $name.' PBI 17',
            'email' => Str::slug($name).'-pbi17@example.test',
            'password' => self::PASSWORD,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function createEducationFixture(): void
    {
        foreach ([
            '0001_01_01_000000_create_users_table',
            '2026_11_07_000001_add_is_active_to_users_table',
            '2026_11_30_000001_create_artikel_table',
            '2026_12_01_000001_create_kategori_edukasi_table',
            '2026_12_01_000002_add_kategori_id_to_artikel_table',
        ] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }

        // The project's role column is provisioned outside the Laravel migrations.
        Schema::table('users', fn (Blueprint $table) => $table->string('role'));

        // Warga passes through the map and homepage before opening the article list.
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable();
            $table->string('nama_wilayah');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->integer('jumlah_kk_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
        });

        $this->admin = $this->createUser('Admin', 'admin');
        $this->warga = $this->createUser('Warga', 'masyarakat');
    }
}
