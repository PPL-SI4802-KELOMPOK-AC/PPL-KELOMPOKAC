<?php

namespace Tests\Integration\TiDB;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;
use Throwable;

abstract class TiDbIntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('TIDB_INTEGRATION_WRITE') !== '1') {
            $this->markTestSkipped('Persistent TiDB fixture writes require explicit opt-in.');
        }
        parent::setUp();
    }

    public function createApplication()
    {
        $configuration = TiDbTestTarget::configuration();
        $pdo = TiDbTestTarget::connect($configuration);
        TiDbTestTarget::verifySchema($pdo);
        $pdo = null;

        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Do not run the integration suite with cached application configuration.');
        }
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void {}
        });
        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($configuration) {
            $app->detectEnvironment(static fn () => 'testing');
            $app['config']->set([
                'app.env' => 'testing', 'app.debug' => false, 'app.url' => 'http://localhost',
                'app.key' => 'base64:'.base64_encode(random_bytes(32)),
                'database.default' => TiDbTestTarget::CONNECTION,
                'database.connections' => [TiDbTestTarget::CONNECTION => $configuration],
                'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync',
                'mail.default' => 'array', 'logging.default' => 'null', 'filesystems.default' => 'local',
                'filesystems.disks.r2' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/pbi-tidb-'.bin2hex(random_bytes(12)), 'throw' => true],
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function guardWrite(): void
    {
        if (getenv('TIDB_INTEGRATION_WRITE') !== '1'
            || config('database.default') !== TiDbTestTarget::CONNECTION
            || array_keys(config('database.connections')) !== [TiDbTestTarget::CONNECTION]
            || DB::connection()->getDatabaseName() !== TiDbTestTarget::DATABASE) {
            throw new RuntimeException('Persistent fixture write rejected.');
        }
        try {
            TiDbTestTarget::verify(DB::connection()->getPdo());
        } catch (Throwable) {
            throw new RuntimeException('Live TiDB target could not be verified before writing.');
        }
    }

    protected function dedicatedActor(string $pbi): User
    {
        $this->guardWrite();
        $id = getenv('TIDB_'.$pbi.'_ACTOR_ID');
        if (! $id || ! ctype_digit($id)) {
            $this->markTestSkipped('A dedicated testing actor must be provided for '.$pbi.'.');
        }
        $actor = User::query()->find($id);
        if (! $actor || $actor->role !== 'pemerintah' || ! $actor->is_active
            || ! str_starts_with($actor->name, 'AUTO-TC-'.$pbi.'-')
            || ! str_ends_with(strtolower($actor->email), '@example.test')) {
            throw new RuntimeException('The specified actor is not a dedicated active Government test account.');
        }

        return $actor;
    }

    protected function marker(string $pbi): string
    {
        return 'AUTO-TC-'.$pbi.'-'.bin2hex(random_bytes(8));
    }

    protected function reportFixture(array $fixture): void
    {
        fwrite(STDOUT, PHP_EOL.'TIDB_FIXTURE '.json_encode(['database' => TiDbTestTarget::DATABASE] + $fixture, JSON_THROW_ON_ERROR).PHP_EOL);
    }
}
