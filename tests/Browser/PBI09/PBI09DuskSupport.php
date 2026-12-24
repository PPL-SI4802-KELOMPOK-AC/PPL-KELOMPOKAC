<?php

namespace Tests\Browser\PBI09;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\SubmissionFixture;

trait PBI09DuskSupport
{
    use DraftEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$testDatabase, DB::connection()->getDatabaseName());
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    private function createSchema(): void
    {
        foreach (['riwayat_status_pengajuan', 'bukti_pengajuan', 'lokasi_pengajuan', 'pengajuan_plts', 'wilayah', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        $this->createSubmissionTables();
        $this->createEvidenceAndHistoryTables();
    }

    protected function makeDraft(array $options = []): array
    {
        $email = 'dusk-pbi09-'.Str::uuid().'@example.test';
        $password = 'password-uji-pbi09';
        $user = SubmissionFixture::user('Pengguna Uji PBI09', $email, $password);
        $draft = SubmissionFixture::submission($user, $options['summary'] ?? 'Draft PBI09 untuk pengujian', SubmissionFixture::draftTicket());
        if (($options['location'] ?? true) !== false) {
            $address = $options['address'] ?? SubmissionFixture::address('Kampung Uji PBI09, RT 01');
            SubmissionFixture::location($draft, $address, $options['latitude'] ?? null, $options['longitude'] ?? null);
        }
        for ($number = 1; $number <= (int) ($options['photos'] ?? 0); $number++) {
            SubmissionFixture::photo($draft, "tc-pbi09-foto-{$number}.png");
        }

        return compact('user', 'draft', 'email', 'password');
    }

    protected function removeDraft(array $scenario): void
    {
        SubmissionFixture::removeWithHistory($scenario['draft']);
        $scenario['user']->delete();
    }

    protected function signIn(Browser $browser, string $email, string $password): Browser
    {
        $browser->visit(self::$baseUrl.'/login');
        $browser->type('email', $email)->type('password', $password);
        $browser->press('Masuk');
        return $browser->waitForLocation('/peta-wilayah')->pause($this->demoPauseDuration());
    }

    protected function demoPauseDuration(): int
    {
        $duration = getenv('PBI09_DEMO_PAUSE');

        return $duration === false ? 3000 : max(0, (int) $duration);
    }

    protected function pauseForDemo(Browser $browser): Browser
    {
        $duration = $this->demoPauseDuration();

        return $duration > 0 ? $browser->pause($duration) : $browser;
    }

    protected function appUrl(string $path): string
    {
        return self::$baseUrl.$path;
    }

    protected function openSummary(Browser $browser, array $s): Browser
    {
        return $this->signIn($browser, $s['email'], $s['password'])
            ->visit($this->appUrl('/pengajuan/lokasi/ringkasan'));
    }

    protected function assertRejectedDraft(array $options, string $message, string $path): void
    {
        $s = $this->makeDraft($options);
        try {
            $this->browse(function (Browser $browser) use ($s, $message, $path) {
                $this->openSummary($browser, $s);
                $browser->waitForText($message)->pause($this->demoPauseDuration());
                $browser->assertPathIs($path)->assertSee($message);
                $this->pauseForDemo($browser);
            });
            $this->assertSame('draft', $s['draft']->fresh()->status_terkini);
        } finally {
            $this->removeDraft($s);
        }
    }

    protected function confirmAndSubmit(Browser $browser, array $scenario): void
    {
        $browser->check('#pernyataan')->press('Kirim pengajuan');
        $browser->waitForText('Pengajuan berhasil dikirim')->pause($this->demoPauseDuration());
        $browser->assertPathIs('/pengajuan/lokasi/terkirim/'.$scenario['draft']->id);
    }

    protected function assertDraftSubmitted(array $options, callable $review): void
    {
        $scenario = $this->makeDraft($options);
        try {
            $this->browse(function (Browser $browser) use ($scenario, $review) {
                $this->openSummary($browser, $scenario);
                $review($browser);
                $this->confirmAndSubmit($browser, $scenario);
            });
            $this->assertSame('diajukan', $scenario['draft']->fresh()->status_terkini);
        } finally {
            $this->removeDraft($scenario);
        }
    }

    private function createEvidenceAndHistoryTables(): void
    {
        Schema::create('lokasi_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
        });
        Schema::create('bukti_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->string('nama_file_asli', 255);
            $table->string('path_file', 512)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('ukuran_byte');
            $table->string('keterangan', 255)->nullable();
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->foreignId('diubah_oleh')->constrained('users');
            $table->string('status_sebelumnya')->nullable();
            $table->string('status_baru');
            $table->string('jenis_tindakan', 50);
            $table->string('hasil_verifikasi', 50)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at');
        });
    }

    private function createSubmissionTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable();
            $table->string('kondisi_listrik')->nullable();
        });

        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket', 100)->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('wilayah_id')->nullable();
            $table->text('ringkasan_pengajuan');
            $table->string('status_terkini');
            $table->timestamp('status_diperbarui_pada')->nullable();
        });
    }

    protected function assertRejectedUpload(Browser $browser, string $files, string $message): void
    {
        $browser->attach('#photos', $files)
            ->script("document.querySelector('[data-evidence-submit]').disabled=false;");
        $browser->click('[data-evidence-submit]');
        $browser->waitForText($message)->pause($this->demoPauseDuration());
        $browser->assertPathIs('/pengajuan/lokasi/bukti');
    }
}
