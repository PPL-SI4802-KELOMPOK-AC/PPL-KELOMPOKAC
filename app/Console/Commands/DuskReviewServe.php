<?php

namespace App\Console\Commands;

use App\Services\DuskReviewDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\Process\Process;
use Throwable;

final class DuskReviewServe extends Command
{
    protected $signature = 'dusk:review-serve';

    protected $description = 'Jalankan web review Dusk lokal pada port 8001 dengan database uji tim';

    public function handle(): int
    {
        try {
            $db = DuskReviewDatabase::connect();
            $config = $db->getConfig();
            $router = base_path('tests/Support/tidb-team-browser-router.php');
            if (! is_file($router)) {
                throw new LogicException('Router Dusk TiDB tidak ditemukan.');
            }

            $token = Str::lower(Str::random(12));
            $url = 'http://127.0.0.1:8001';
            $process = new Process([PHP_BINARY, '-S', '127.0.0.1:8001', $router], public_path(), [
                'APP_ENV' => 'testing',
                'APP_URL' => $url,
                'APP_DEBUG' => 'false',
                'APP_CONFIG_CACHE' => storage_path('framework/testing/tidb-review-config-'.$token.'.php'),
                'APP_ROUTES_CACHE' => storage_path('framework/testing/tidb-review-routes-'.$token.'.php'),
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => DuskReviewDatabase::NAME,
                'DB_URL' => '',
                'DATABASE_URL' => '',
                'DB_HOST' => (string) $config['host'],
                'DB_PORT' => (string) $config['port'],
                'DB_USERNAME' => (string) $config['username'],
                'DB_PASSWORD' => (string) $config['password'],
                'MYSQL_ATTR_SSL_CA' => (string) ($config['options'][\PDO::MYSQL_ATTR_SSL_CA] ?? ''),
                'SESSION_DRIVER' => 'file',
                'SESSION_COOKIE' => 'terangdesa_dusk_review_'.$token,
                'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'array',
                'DUSK_TIM_FAIL_HISTORY' => '0',
            ]);
            $process->setTimeout(null);
            $this->info('Web review uji tim: '.$url.'/login');
            $this->line('Database: '.DuskReviewDatabase::NAME.'. Server utama dan .env tidak diubah.');
            $this->line('Tekan Ctrl+C untuk menghentikan server review.');
            try {
                $process->run(function ($type, $buffer) {
                    $this->output->write($buffer);
                });
            } finally {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error('Server review tidak dapat dijalankan. Periksa konfigurasi dan port 8001.');
            return self::FAILURE;
        }
    }
}
