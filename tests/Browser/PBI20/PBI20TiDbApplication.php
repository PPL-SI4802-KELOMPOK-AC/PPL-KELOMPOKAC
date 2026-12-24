<?php

namespace Tests\Browser\PBI20;

use Illuminate\Contracts\Database\LostConnectionDetector as LostConnectionDetectorContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Vite;
use PDO;
use RuntimeException;
use Tests\Integration\TiDB\TiDbTestTarget;
use Tests\Support\TiDbGuiConnection;
use Tests\Support\TiDbGuiLostConnectionDetector;
use Throwable;

final class PBI20TiDbLostConnectionDetector extends TiDbGuiLostConnectionDetector
{
}

final class PBI20TiDbApplication
{
    public static function nonPersistentConfiguration(array $configuration): array
    {
        return TiDbGuiConnection::nonPersistentConfiguration($configuration);
    }

    public static function tlsConfiguration(array $configuration): array
    {
        return TiDbGuiConnection::tlsConfiguration($configuration);
    }

    public static function targetConfiguration(array $configuration): array
    {
        return TiDbGuiConnection::targetConfiguration($configuration);
    }

    public static function connect(array $configuration): PDO
    {
        return TiDbGuiConnection::connect($configuration);
    }

    public static function identity(PDO $pdo): array
    {
        return TiDbGuiConnection::identity($pdo);
    }

    public static function create(string $artifacts, string $url, string $key): Application
    {
        if (! TiDbTestTarget::guiEnabled() || getenv('DB_DUSK_DATABASE') !== TiDbTestTarget::DATABASE
            || getenv('DB_DATABASE') !== TiDbTestTarget::DATABASE) {
            throw new RuntimeException('PBI-20 browser application requires the explicit terangdesa_uji_tim target.');
        }
        $configuration = self::targetConfiguration(self::nonPersistentConfiguration(TiDbTestTarget::configuration()));
        $pdo = self::connect($configuration);
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Cached configuration is not allowed for PBI-20 TiDB GUI.');
        }
        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void {}
        });
        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($configuration, $artifacts, $url, $key) {
            $app->detectEnvironment(static fn () => 'testing');
            $app['config']->set([
                'app.env' => 'testing', 'app.debug' => false, 'app.url' => $url, 'app.key' => $key,
                'database.default' => TiDbTestTarget::CONNECTION, 'database.connections' => [TiDbTestTarget::CONNECTION => $configuration],
                'cache.default' => 'array', 'session.driver' => 'cookie', 'session.cookie' => 'pbi20_read_'.hash('sha256', $key),
                'session.domain' => null, 'session.secure' => false, 'queue.default' => 'sync', 'mail.default' => 'array',
                'logging.default' => 'single', 'logging.channels.single.path' => $artifacts.'/laravel.log', 'view.compiled' => $artifacts,
                'filesystems.default' => 'local', 'filesystems.disks.r2' => ['driver' => 'local', 'root' => $artifacts.'/evidence', 'throw' => true],
            ]);
        });
        $app->singleton(LostConnectionDetectorContract::class, PBI20TiDbLostConnectionDetector::class);
        $app->booted(static function ($app) use ($pdo) {
            $connection = $app['db']->connection();
            $connection->setPdo($pdo)->setReadPdo($pdo);
            self::configureReconnector($connection, $app['config']->get('database.connections.'.TiDbTestTarget::CONNECTION));
        });
        $app->afterResolving(Vite::class, static fn (Vite $vite) => $vite->useHotFile($artifacts.'/unused.hot'));

        return $app;
    }

    public static function configureReconnector(Connection $connection, array $configuration, ?callable $connector = null): void
    {
        TiDbGuiConnection::configureReconnector($connection, $configuration, $connector);
    }
}
