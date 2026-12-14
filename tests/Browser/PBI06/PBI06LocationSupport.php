<?php

namespace Tests\Browser\PBI06;

use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

trait PBI06LocationSupport
{
    private static ?Process $testServer = null;

    private static ?string $testDatabase = null;

    private static int $driverPort;

    private static array $originalEnvironment = [];

    #[BeforeClass]
    public static function prepare(): void
    {
        $root = dirname(__DIR__, 3);
        if (is_file($root.'/public/hot') || ! is_file($root.'/public/build/manifest.json')) {
            throw new RuntimeException('Hentikan Vite dev server, hapus public/hot yang usang, lalu jalankan npm.cmd run build.');
        }
        $directory = $root.'/storage/framework/testing';
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder database uji tidak dapat dibuat.');
        }
        $token = bin2hex(random_bytes(8));
        self::$testDatabase = $directory.'/pbi06-dusk-'.$token.'.sqlite';
        $file = fopen(self::$testDatabase, 'x');
        if ($file === false) {
            throw new RuntimeException('Database SQLite uji tidak dapat dibuat.');
        }
        fclose($file);

        // Idempotent: membersihkan proses/berkas milik kelas ini juga saat setup gagal.
        register_shutdown_function([self::class, 'cleanUpTestEnvironment']);
        try {
            $port = self::freePort();
            self::$driverPort = self::freePort();
            $environment = self::configureEnvironment($directory, $token, $port);
            self::startLocationServer($root, $port, $environment);

            // Port sendiri agar tidak mengganggu ChromeDriver/PBI lain.
            static::startChromeDriver(['--port='.self::$driverPort]);
            self::waitForPort(self::$driverPort, static::$chromeProcess, 'ChromeDriver');
            static::afterClass(static function () {
                self::cleanUpTestEnvironment();
            });
        } catch (Throwable $exception) {
            static::stopChromeDriver();
            self::cleanUpTestEnvironment();
            throw $exception;
        }
    }

    /** Chrome selalu terlihat untuk PBI-06, tanpa mengubah DuskTestCase PBI lain. */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--window-size=1920,1080', '--disable-search-engine-choice-screen', '--disable-smooth-scrolling',
        ]);

        return RemoteWebDriver::create(
            'http://127.0.0.1:'.self::$driverPort,
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
        );
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Port uji tidak tersedia: '.$error);
        }
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitForPort(int $port, Process $process, string $label): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) {
                throw new RuntimeException($label.' gagal dimulai. Periksa PHP/ChromeDriver yang terpasang.');
            }
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        throw new RuntimeException($label.' belum siap setelah 10 detik.');
    }

    public static function cleanUpTestEnvironment(): void
    {
        self::$testServer?->stop();
        self::$testServer = null;
        if (self::$testDatabase !== null) {
            foreach ([self::$testDatabase, self::$testDatabase.'-wal', self::$testDatabase.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            self::$testDatabase = null;
        }
        foreach (self::$originalEnvironment as $key => $original) {
            if ($original['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $original['env'];
            }
            if ($original['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $original['server'];
            }
            putenv($original['process'] === false ? $key : $key.'='.$original['process']);
        }
        self::$originalEnvironment = [];
    }

    protected const EMAIL = 'pbi06-dusk@example.test';

    protected const PASSWORD = 'pbi06-browser-test';

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('PBI06_DUSK_TESTS') !== '1') {
            $this->markTestSkipped('Aktifkan PBI06_DUSK_TESTS=1 dengan server dan database SQLite uji terisolasi.');
        }

        $this->assertSame('testing', app()->environment(), 'Tes PBI-06 hanya boleh berjalan di APP_ENV=testing.');
        $this->assertSame('sqlite', config('database.default'), 'Tes PBI-06 hanya boleh memakai SQLite.');
        $this->assertSame(
            (string) getenv('APP_URL'),
            rtrim((string) config('app.url'), '/'),
            'URL harus sesuai server uji yang dibuat test case.'
        );
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/config.php'));

        $databasePath = (string) config('database.connections.sqlite.database');
        $testingDirectory = realpath(storage_path('framework/testing'));
        $this->assertNotFalse($testingDirectory);
        $this->assertSame($testingDirectory, realpath(dirname($databasePath)));
        $this->assertMatchesRegularExpression('/^pbi06-dusk-[a-f0-9-]+\.sqlite$/i', basename($databasePath));
        if (! is_file($databasePath)) {
            $handle = fopen($databasePath, 'x');
            $this->assertNotFalse($handle);
            fclose($handle);
        }

        config(['database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $this->prepareLocationFixture();
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    protected function signIn(Browser $browser): Browser
    {
        $browser->driver->manage()->deleteAllCookies();
        $browser->visit('/pengajuan/lokasi')->assertPathIs('/login');
        $browser->type('email', self::EMAIL)->type('password', self::PASSWORD);
        $browser->press('Masuk');
        $browser->waitForText('Pemohon Dusk PBI-06', 30)->pause(1500);
        return $browser->visit('/pengajuan/lokasi')
            ->waitUntil('document.querySelector("#kabupaten").disabled === false');
    }

    protected function fillLocation(Browser $browser): void
    {
        $this->signIn($browser)->select('kabupaten', '3205')
            ->waitUntil('document.querySelector("#kecamatan").disabled === false')
            ->select('kecamatan', 'Cikelet')->select('desa', '32.05.30.2010')
            ->type('alamat', 'Kampung Uji, RT 03 / RW 02');
        $browser->waitUntil('document.querySelector("[data-location-next]").disabled === false');
    }

    // Submit the actual browser form, bypassing client constraints deliberately:
    // exception cases must verify server validation even for tampered requests.
    protected function submitInvalid(Browser $browser, array $changes, string $message): void
    {
        $json = json_encode($changes, JSON_THROW_ON_ERROR);
        $browser->script("const form = document.querySelector('[data-location-form]');
            for (const [name, value] of Object.entries($json)) {
                const field = form.elements.namedItem(name);
                if (field.tagName === 'SELECT') field.add(new Option(value, value));
                field.value = value;
            }
            HTMLFormElement.prototype.submit.call(form);");
        $browser->waitForText($message);
        $browser->assertPathIs('/pengajuan/lokasi')->assertSee($message);
        $this->assertDatabaseCount('pengajuan_plts', 0);
        $this->assertDatabaseCount('lokasi_pengajuan', 0);
    }

    private function createLocationAndEvidenceTables(): void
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
            $table->enum('status_sebelumnya', ['diajukan', 'diperiksa', 'diverifikasi', 'diproses', 'selesai', 'ditolak'])->nullable();
            $table->enum('status_baru', ['diajukan', 'diperiksa', 'diverifikasi', 'diproses', 'selesai', 'ditolak']);
            $table->string('jenis_tindakan', 50);
            $table->string('hasil_verifikasi', 50)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at')->useCurrent();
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
            $table->timestamps();
        });

        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket', 50)->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('wilayah_id')->nullable();
            $table->string('ringkasan_pengajuan');
            $table->enum('status_terkini', ['draft', 'diajukan', 'diperiksa', 'diverifikasi', 'diproses', 'selesai', 'ditolak']);
            $table->timestamp('status_diperbarui_pada')->useCurrent();
        });
    }

    private static function configureEnvironment(string $directory, string $token, int $port): array
    {
        $environment = [
            'PBI06_DUSK_TESTS' => '1', 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/pbi06-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/pbi06-routes-'.$token.'.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::$testDatabase, 'DB_URL' => '', 'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => 'pbi06_dusk_'.$token, 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
        ];
        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'process' => getenv($key),
            ];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }

        return $environment;
    }

    private function prepareLocationFixture(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['riwayat_status_pengajuan', 'bukti_pengajuan', 'lokasi_pengajuan', 'pengajuan_plts', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        $this->createSubmissionTables();
        $this->createLocationAndEvidenceTables();

        $this->owner = new User([
            'name' => 'Pemohon Dusk PBI-06',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);
        $this->owner->role = 'masyarakat';
        $this->owner->save();
    }

    private static function startLocationServer(string $root, int $port, array $environment): void
    {
        self::$testServer = new Process([
            PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public',
            $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        ], $root.'/public', $environment);
        self::$testServer->setTimeout(null)->disableOutput();
        self::$testServer->start();
        self::waitForPort($port, self::$testServer, 'Server Laravel uji');
    }
}
