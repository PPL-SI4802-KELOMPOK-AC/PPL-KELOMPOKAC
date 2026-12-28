<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

trait RunsEducationServer
{
    private function freePort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Port lokal PBI 16 tidak tersedia: '.$error);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr(strrchr($address, ':'), 1);
    }

    private function startLocalProcess(Process $process, int $port, string $label): void
    {
        $process->setTimeout(null)->start();
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (! $process->isRunning()) {
                throw new RuntimeException($label.' gagal dimulai: '.$process->getErrorOutput());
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

    private function configureEducationEnvironment(int $port): array
    {
        $environment = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $this->runtime.'/config.php',
            'APP_ROUTES_CACHE' => $this->runtime.'/routes.php',
            'VIEW_COMPILED_PATH' => $this->runtime,
            'LARAVEL_STORAGE_PATH' => $this->runtime,
            'LOG_CHANNEL' => 'stderr',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->database,
            'DB_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'cookie',
            'SESSION_COOKIE' => basename($this->runtime),
            'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => 'false',
            'QUEUE_CONNECTION' => 'sync',
            'BCRYPT_ROUNDS' => '4',
        ];

        foreach ($environment as $key => $value) {
            $this->originalEnvironment[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        return $environment;
    }
}
