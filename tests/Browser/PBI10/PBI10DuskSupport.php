<?php

namespace Tests\Browser\PBI10;

use App\Models\PengajuanPlts;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\SubmissionFixture;

trait PBI10DuskSupport
{
    use HistoryEnvironment;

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
        foreach (['riwayat_status_pengajuan', 'lokasi_pengajuan', 'pengajuan_plts', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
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
        $this->createLocationAndHistoryTables();
    }

    protected function makeUser(string $name = 'Pengguna Uji PBI10', string $role = 'masyarakat'): array
    {
        $email = 'dusk-pbi10-'.Str::uuid().'@example.test';
        $password = 'password-uji-pbi10';
        $user = SubmissionFixture::user($name, $email, $password, $role);

        return compact('user', 'email', 'password');
    }

    protected function makeSubmission(User $user, array $options = []): PengajuanPlts
    {
        $submission = new PengajuanPlts;
        $submission->user_id = $user->id;
        $submission->nomor_tiket = $options['ticket'] ?? 'PBI10-'.Str::upper(Str::random(14));
        $submission->ringkasan_pengajuan = $options['summary'] ?? 'Pengajuan uji riwayat PBI10';
        $submission->status_terkini = $options['status'] ?? 'diajukan';
        $submission->status_diperbarui_pada = $options['status_updated_at'] ?? now();
        $submission->save();

        if (($options['location'] ?? true) !== false) {
            $address = array_key_exists('address', $options)
                ? $options['address']
                : SubmissionFixture::address('Kampung Uji PBI10, RT 01');
            if ($address !== null) {
                SubmissionFixture::location($submission, $address);
            }
        }

        $submittedAt = $options['submitted_at'] ?? now();
        if ($submittedAt !== false) {
            $this->addInitialHistory($submission, $user, $submittedAt);
        }

        return $submission;
    }

    protected function addInitialHistory(
        PengajuanPlts $submission,
        User $user,
        CarbonInterface|string $createdAt,
    ): void {
        DB::table('riwayat_status_pengajuan')->insert([
            'pengajuan_id' => $submission->id,
            'diubah_oleh' => $user->id,
            'status_sebelumnya' => null,
            'status_baru' => $submission->status_terkini,
            'jenis_tindakan' => 'pengajuan_baru',
            'hasil_verifikasi' => null,
            'catatan' => 'Catatan awal uji PBI10.',
            'created_at' => $createdAt,
        ]);
    }

    protected function signIn(Browser $browser, array $account): Browser
    {
        $browser->visit(self::$baseUrl.'/login');
        $browser->type('email', $account['email'])->type('password', $account['password']);
        $browser->press('Masuk');
        return $browser->waitForLocation('/peta-wilayah')->pause($this->demoPauseDuration());
    }

    protected function demoPauseDuration(): int
    {
        $duration = getenv('PBI10_DEMO_PAUSE');

        return $duration === false ? 3000 : max(0, (int) $duration);
    }

    protected function appUrl(string $path): string
    {
        return self::$baseUrl.$path;
    }

    protected function openHistory(Browser $browser, array $account): Browser
    {
        return $this->signIn($browser, $account)
            ->visit($this->appUrl('/pengajuan/riwayat'))
            ->pause($this->demoPauseDuration());
    }

    protected function submissionWithoutDate(User $owner, string $ticket, string $status = 'diajukan'): PengajuanPlts
    {
        return $this->makeSubmission($owner, [
            'ticket' => $ticket,
            'status' => $status,
            'submitted_at' => false,
        ]);
    }

    private function createLocationAndHistoryTables(): void
    {
        Schema::create('lokasi_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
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

    private function assertHistoryVisibility(Browser $browser, PengajuanPlts $visible, PengajuanPlts $hidden): Browser
    {
        return $browser
            ->assertSeeIn('tbody', $visible->nomor_tiket)
            ->assertDontSeeIn('tbody', $hidden->nomor_tiket)
            ->assertSeeIn('.history-results', 'Menampilkan 1–1 dari 1 pengajuan');
    }

    private function assertFirstHistoryRow(array $account, array $values): void
    {
        $this->browse(function (Browser $browser) use ($account, $values) {
            $this->openHistory($browser, $account);
            foreach ($values as $value) {
                $browser->assertSeeIn('tbody tr:first-child', $value);
            }
        });
    }
}
