<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use PDO;
use RuntimeException;
use Tests\Integration\TiDB\TiDbTestTarget;
 

final class TiDbGuiConnection
{
    public static function nonPersistentConfiguration(array $configuration): array
    {
        unset($configuration['options'][PDO::ATTR_PERSISTENT]);

        return $configuration;
    }

    public static function tlsConfiguration(array $configuration): array
    {
        $options = $configuration['options'] ?? [];
        if (! is_string($options[PDO::MYSQL_ATTR_SSL_CA] ?? null)
            || trim($options[PDO::MYSQL_ATTR_SSL_CA]) === ''
            || ($options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null) !== true) {
            throw new RuntimeException('TiDB GUI requires a verified TLS CA configuration.');
        }

        return $configuration;
    }

    public static function targetConfiguration(array $configuration): array
    {
        if (($configuration['database'] ?? null) !== TiDbTestTarget::DATABASE) {
            throw new RuntimeException('TiDB GUI must use the terangdesa_uji_tim database.');
        }

        return self::tlsConfiguration(self::nonPersistentConfiguration($configuration));
    }

    public static function connect(array $configuration): PDO
    {
        $configuration = self::targetConfiguration($configuration);
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return TiDbTestTarget::connect($configuration);
            } catch (RuntimeException $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
                usleep(300000);
            }
        }

        throw new RuntimeException('TiDB GUI connection unavailable.');
    }

    public static function identity(PDO $pdo): array
    {
        $identity = TiDbTestTarget::verify($pdo);
        $identity['tls'] = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM)[1] ?? '';
        if ($identity['tls'] === '') {
            throw new RuntimeException('TiDB GUI requires an encrypted connection.');
        }

        return $identity;
    }

    public static function configureReconnector(Connection $connection, array $configuration, ?callable $connector = null): void
    {
        $configuration = self::targetConfiguration($configuration);
        $connector ??= static fn (array $config): PDO => self::connect($config);

        $connection->setReconnector(static function (Connection $connection) use ($configuration, $connector): void {
            $connection->disconnect();
            $pdo = $connector($configuration);
            $connection->setPdo($pdo)->setReadPdo($pdo);
        });
    }
}
