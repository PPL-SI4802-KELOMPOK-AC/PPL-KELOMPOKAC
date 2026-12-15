<?php

namespace Tests\Support;

trait IsolatesDuskEnvironment
{
    private static function localEnvironment(string $directory, string $token, int $port): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/'.self::SERVER_PREFIX.'-config-'.$token.'.php',
            'APP_ROUTES_CACHE' => $directory.'/'.self::SERVER_PREFIX.'-routes-'.$token.'.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => self::$testDatabase,
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => self::SERVER_PREFIX.'_dusk_'.$token,
            'SESSION_SECURE_COOKIE' => 'false',
            'SESSION_DOMAIN' => 'null',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    private static function applyEnvironment(array $environment): void
    {
        foreach ($environment as $key => $value) {
            self::$originalEnvironment[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'process' => getenv($key),
            ];

            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
    }

    private static function restoreEnvironment(): void
    {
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
}
