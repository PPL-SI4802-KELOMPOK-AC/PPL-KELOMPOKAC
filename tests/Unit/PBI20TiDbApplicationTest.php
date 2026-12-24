<?php

namespace Tests\Unit;

use Illuminate\Database\Connection;
use PDO;
use PDOException;
use Tests\Browser\PBI20\PBI20TiDbApplication;
use Tests\Browser\PBI20\PBI20TiDbLostConnectionDetector;
use Tests\TestCase;

final class PBI20TiDbApplicationTest extends TestCase
{
    public function test_tidb_configuration_is_always_non_persistent(): void
    {
        $ca = 'C:/certs/isrg-root-x1.pem';
        $configuration = PBI20TiDbApplication::nonPersistentConfiguration([
            'options' => [
                PDO::ATTR_PERSISTENT => true,
                PDO::MYSQL_ATTR_SSL_CA => $ca,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
                PDO::ATTR_TIMEOUT => 10,
            ],
        ]);

        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $configuration['options']);
        $this->assertSame($ca, $configuration['options'][PDO::MYSQL_ATTR_SSL_CA]);
        $this->assertTrue($configuration['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]);
        $this->assertSame(10, $configuration['options'][PDO::ATTR_TIMEOUT]);
    }

    public function test_windows_tls_disconnect_is_detected_as_a_lost_connection(): void
    {
        $detector = new PBI20TiDbLostConnectionDetector;

        $this->assertTrue($detector->causedByLostConnection(new PDOException(
            'PDO::prepare(): SSL: An existing connection was forcibly closed by the remote host'
        )));
    }

    public function test_reconnector_replaces_both_read_and_write_pdos(): void
    {
        $old = $this->pdoDouble();
        $fresh = $this->pdoDouble();
        $connection = new Connection($old, 'testing');
        $receivedConfiguration = null;
        $ca = 'C:/certs/isrg-root-x1.pem';

        PBI20TiDbApplication::configureReconnector(
            $connection,
            ['database' => 'terangdesa_uji_tim', 'options' => [
                PDO::ATTR_PERSISTENT => true,
                PDO::MYSQL_ATTR_SSL_CA => $ca,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
            ]],
            static function (array $configuration) use ($fresh, &$receivedConfiguration): PDO {
                $receivedConfiguration = $configuration;

                return $fresh;
            },
        );

        $connection->reconnect();

        $this->assertSame($fresh, $connection->getRawPdo());
        $this->assertSame($fresh, $connection->getRawReadPdo());
        $this->assertSame('terangdesa_uji_tim', $receivedConfiguration['database']);
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $receivedConfiguration['options']);
        $this->assertSame($ca, $receivedConfiguration['options'][PDO::MYSQL_ATTR_SSL_CA]);
        $this->assertTrue($receivedConfiguration['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]);
    }

    private function pdoDouble(): PDO
    {
        return new class extends PDO
        {
            public function __construct() {}
        };
    }
}
