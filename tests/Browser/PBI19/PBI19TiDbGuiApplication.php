<?php

namespace Tests\Browser\PBI19;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Database\LostConnectionDetector as LostConnectionDetectorContract;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Vite;
use PDO;
use RuntimeException;
use Tests\Integration\TiDB\TiDbTestTarget;
use Tests\Support\TiDbGuiConnection;
use Tests\Support\TiDbGuiLostConnectionDetector;

final class PBI19TiDbGuiApplication
{
    public static function connect(array $configuration): PDO
    {
        return TiDbGuiConnection::connect($configuration);
    }

    public static function create(): Application
    {
        if (! TiDbTestTarget::guiEnabled() || getenv('DB_DATABASE') !== TiDbTestTarget::DATABASE
            || getenv('DB_DUSK_DATABASE') !== TiDbTestTarget::DATABASE
            || ! preg_match('/\AAUTO-TC-PBI19-GUI-[a-f0-9]{16} \z/', getenv('PBI19_GUI_MARKER') ?: '')) {
            throw new RuntimeException('TiDB GUI target rejected.');
        }
        $configuration = TiDbGuiConnection::targetConfiguration(TiDbTestTarget::duskConfiguration());
        // Verify the actual network target before Laravel receives any database configuration.
        $pdo = self::connect($configuration);
        $root = dirname(__DIR__, 3);
        $app = require $root.'/bootstrap/app.php';
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Cached configuration is not allowed for TiDB GUI tests.');
        }
        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void {}
        });
        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($configuration) {
            $app->detectEnvironment(static fn () => 'testing');
            $app['config']->set([
                'app.env' => 'testing', 'app.debug' => false, 'app.url' => getenv('APP_URL'), 'app.key' => getenv('APP_KEY'),
                'database.default' => TiDbTestTarget::CONNECTION, 'database.connections' => [TiDbTestTarget::CONNECTION => $configuration],
                'cache.default' => 'array', 'map.snapshot_cache_store' => 'array', 'session.driver' => 'cookie',
                'session.cookie' => getenv('SESSION_COOKIE'), 'session.domain' => null, 'session.secure' => false,
                'queue.default' => 'sync', 'mail.default' => 'array', 'logging.default' => 'null',
                'filesystems.default' => 'local', 'filesystems.disks.r2' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/pbi19-gui-evidence', 'throw' => true],
            ]);
        });
        $app->afterResolving(Vite::class, static fn (Vite $vite) => $vite->useHotFile($root.'/storage/framework/testing/pbi19-tidb-unused.hot'));
        $app->singleton(LostConnectionDetectorContract::class, TiDbGuiLostConnectionDetector::class);
        $app->booted(static function ($app) use ($pdo) {
            $connection = $app['db']->connection();
            $connection->setPdo($pdo)->setReadPdo($pdo);
            TiDbGuiConnection::configureReconnector(
                $connection,
                $app['config']->get('database.connections.'.TiDbTestTarget::CONNECTION),
            );
        });

        return $app;
    }
}
