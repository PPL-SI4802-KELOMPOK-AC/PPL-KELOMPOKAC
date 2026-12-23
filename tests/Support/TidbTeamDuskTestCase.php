<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\DuskTestCase;

abstract class TidbTeamDuskTestCase extends DuskTestCase
{
    private ?Process $timServer = null;

    protected function baseUrl(): string
    {
        $database = env('DB_DUSK_DATABASE');
        if ($database !== 'terangdesa_uji_tim') {
            throw new RuntimeException('Atur DB_DUSK_DATABASE=terangdesa_uji_tim untuk tes Dusk TiDB.');
        }
        if (app()->configurationIsCached()) {
            throw new RuntimeException('Jalankan php artisan config:clear sebelum tes Dusk TiDB.');
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $database,
            'database.connections.mysql.url' => null,
        ]);
        DB::purge('mysql');

        $listener = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
        if ($listener === false) {
            throw new RuntimeException('Port lokal untuk server Dusk tidak tersedia.');
        }
        $address = stream_socket_get_name($listener, false);
        fclose($listener);
        $url = 'http://'.$address;
        $token = Str::lower(Str::random(12));
        $this->timServer = new Process([
            PHP_BINARY, '-S', $address,
            base_path('tests/Support/tidb-team-browser-router.php'),
        ], public_path(), [
            'APP_ENV' => 'testing',
            'APP_URL' => $url,
            'APP_DEBUG' => 'false',
            'APP_CONFIG_CACHE' => storage_path('framework/testing/tidb-config-'.$token.'.php'),
            'APP_ROUTES_CACHE' => storage_path('framework/testing/tidb-routes-'.$token.'.php'),
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => $database,
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'SESSION_COOKIE' => 'tidb_dusk_'.$token,
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ] + $this->testServerFlags());
        $this->timServer->setTimeout(null)->disableOutput();
        $this->timServer->start();

        $deadline = microtime(true) + 10;
        do {
            $probe = @stream_socket_client('tcp://'.$address, $errorNumber, $errorMessage, 0.25);
            if ($probe !== false) {
                fclose($probe);
                return $url;
            }
            usleep(100000);
        } while ($this->timServer->isRunning() && microtime(true) < $deadline);

        $this->timServer->stop();
        throw new RuntimeException('Server lokal Dusk TiDB gagal dimulai.');
    }

    protected function tearDown(): void
    {
        try {
            $this->timServer?->stop(1);
            DB::disconnect('mysql');
        } finally {
            parent::tearDown();
        }
    }

    protected function newBrowser($driver): ReviewBrowser
    {
        $step = getenv('DUSK_STEP_PAUSE');
        $typing = getenv('DUSK_TYPING_PAUSE');

        return new ReviewBrowser($driver, $step === false ? 3000 : max(0, (int) $step),
            $typing === false ? 0 : max(0, (int) $typing));
    }

    protected function testServerFlags(): array
    {
        return [];
    }

    protected function teamAccounts(): array
    {
        $this->assertTeamDatabase();

        $staff = User::where('email', 'petugas@tim-uji.example.test')->sole();
        $owner = User::where('email', 'warga-a@tim-uji.example.test')->sole();
        $path = getenv('TIDB_TIM_CREDENTIALS');
        $paths = $path ? [$path] : File::glob(storage_path('app/akun-uji-tim-*.json'));

        foreach ($paths as $path) {
            if (! is_readable($path)) {
                continue;
            }
            $credentials = json_decode(File::get($path), true);
            if (($credentials['petugas']['email'] ?? null) === $staff->email
                && ($credentials['warga-a']['email'] ?? null) === $owner->email
                && Hash::check($credentials['petugas']['password'] ?? '', $staff->password)
                && Hash::check($credentials['warga-a']['password'] ?? '', $owner->password)) {
                return [$staff, $owner, $credentials];
            }
        }

        $this->fail('File kredensial akun uji yang cocok dengan schema tim tidak ditemukan.');
    }

    protected function assertTeamDatabase(): void
    {
        $server = DB::selectOne('SELECT DATABASE() AS nama, VERSION() AS versi');
        $this->assertSame('terangdesa_uji_tim', $server->nama);
        $this->assertStringContainsString('TiDB', $server->versi);
    }

    protected function createAssignedTicket(
        User $staff,
        User $owner,
        string $case,
        string $status = 'diajukan',
        ?string $outcome = 'layak',
        bool $final = true,
    ): array {
        $ticket = 'PLTS-DUSK-'.$case.'-'.Str::upper(Str::random(12));

        $id = DB::transaction(function () use ($staff, $owner, $ticket, $status, $outcome, $final) {
            $id = DB::table('pengajuan_plts')->insertGetId([
                'nomor_tiket' => $ticket, 'user_id' => $owner->id, 'ringkasan_pengajuan' => 'Bukti uji Dusk di TiDB tim',
                'status_terkini' => $status, 'status_diperbarui_pada' => now(),
            ]);
            DB::table('inspection_assignments')->insert([
                'pengajuan_id' => $id, 'staff_id' => $staff->id, 'assigned_by' => $staff->id, 'assigned_at' => now(),
            ]);
            if ($outcome !== null) {
                DB::table('verification_results')->insert([
                    'pengajuan_id' => $id, 'outcome' => $outcome, 'is_final' => $final,
                    'saved_by' => $staff->id, 'saved_at' => now(),
                    'finalized_by' => $final ? $staff->id : null, 'finalized_at' => $final ? now() : null,
                ]);
            }
            if ($status === 'diverifikasi') {
                DB::table('riwayat_status_pengajuan')->insert([
                    'pengajuan_id' => $id, 'diubah_oleh' => $staff->id, 'status_sebelumnya' => 'diajukan',
                    'status_baru' => $status, 'jenis_tindakan' => 'tindak_lanjut', 'created_at' => now(),
                ]);
            }

            return $id;
        });

        fwrite(STDERR, "\nTiDB terangdesa_uji_tim · {$ticket} · ID pengajuan {$id}\n");

        return [$id, $ticket];
    }

    protected function signIn(ReviewBrowser $browser, array $account): void
    {
        $browser->visit('/login')->waitFor('#email')->type('email', $account['email'])
            ->type('password', $account['password'])->press('Masuk')->waitUntilMissing('#password');
    }
}
