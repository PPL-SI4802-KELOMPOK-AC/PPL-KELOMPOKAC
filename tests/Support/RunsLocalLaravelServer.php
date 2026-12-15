<?php

namespace Tests\Support;

use Symfony\Component\Process\Process;

trait RunsLocalLaravelServer
{
    use IsolatesDuskEnvironment;

    private static function configureEnvironment(string $directory, string $token, int $port): array
    {
        $environment = self::localEnvironment($directory, $token, $port) + [
            'VIEW_COMPILED_PATH' => $directory,
            'LOG_CHANNEL' => 'stderr',
        ];

        self::applyEnvironment($environment);

        return $environment;
    }

    private static function startLaravelServer(string $root, int $port, array $environment): void
    {
        self::$testServer = new Process([
            PHP_BINARY,
            '-S',
            '127.0.0.1:'.$port,
            '-t',
            $root.'/public',
            $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        ], $root.'/public', $environment);

        self::$testServer->setTimeout(null)->disableOutput();
        self::$testServer->start();

        self::waitForPort($port, self::$testServer, 'Server Laravel uji');
    }
}
