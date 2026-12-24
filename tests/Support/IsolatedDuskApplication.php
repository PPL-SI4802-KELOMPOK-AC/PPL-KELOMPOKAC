<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Vite;
use RuntimeException;

final class IsolatedDuskApplication
{
    public static function create(string $database, string $url, string $key, ?string $storage = null): Application
    {
        $root = dirname(__DIR__, 2);
        $directory = realpath($root.'/storage/framework/testing');
        if ($directory === false
            || ! preg_match('/\Apbi(09|10|19)-dusk-([a-f0-9]{16})\.sqlite\z/', basename($database), $matches)
            || ! is_file($database) || realpath($database) !== $directory.DIRECTORY_SEPARATOR.basename($database)) {
            throw new RuntimeException('Dusk requires its own temporary SQLite database.');
        }

        if ($storage !== null && (! is_dir($storage)
            || realpath($storage) !== $directory.DIRECTORY_SEPARATOR.'pbi'.$matches[1].'-storage-'.$matches[2])) {
            throw new RuntimeException('Dusk requires its own temporary storage directory.');
        }

        $app = require $root.'/bootstrap/app.php';
        if ($storage !== null) {
            $app->useStoragePath($storage);
        }
        // A previous test may have loaded values into the shared Dotenv repository.
        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void {}
        });
        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($database, $url, $key, $storage) {
            $app->detectEnvironment(static fn () => 'testing');
            $app['config']->set([
                'app.env' => 'testing',
                'app.debug' => false,
                'app.url' => $url,
                'app.key' => $key,
                'database.default' => 'sqlite',
                'database.connections' => ['sqlite' => [
                    'driver' => 'sqlite', 'database' => $database, 'foreign_key_constraints' => true,
                ]],
                'cache.default' => 'array',
                'map.snapshot_cache_store' => 'array',
                'session.driver' => $storage === null ? 'cookie' : 'file',
                'session.cookie' => 'dusk_'.hash('sha256', $database),
                'session.domain' => null,
                'session.secure' => false,
                'queue.default' => 'sync',
                'mail.default' => 'array',
                'filesystems.default' => 'local',
                'filesystems.disks.r2' => [
                    'driver' => 'local', 'root' => $storage === null ? $database.'-evidence' : $storage.'/app/evidence', 'throw' => true,
                ],
                'hashing.bcrypt.rounds' => 4,
            ]);
            if ($storage !== null) {
                $app['config']->set('session.files', $storage.'/framework/sessions');
                $app['config']->set('view.compiled', $storage.'/framework/views');
            }
        });
        $app->afterResolving(Vite::class, static fn (Vite $vite) => $vite->useHotFile($database.'-unused.hot'));

        return $app;
    }

    public static function fromEnvironment(): Application
    {
        return self::create(
            getenv('DB_DATABASE') ?: '',
            getenv('APP_URL') ?: '',
            getenv('APP_KEY') ?: '',
            getenv('LARAVEL_STORAGE_PATH') ?: null,
        );
    }
}
