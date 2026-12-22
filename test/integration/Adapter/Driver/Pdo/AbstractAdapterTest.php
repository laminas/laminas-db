<?php

namespace LaminasIntegrationTest\Db\Adapter\Driver\Pdo;

use Laminas\Db\Adapter\Adapter;
use PHPUnit\Framework\TestCase;

use function gc_collect_cycles;
use function getmypid;
use function shell_exec;
use function usleep;

/**
 * @property Adapter $adapter
 */
abstract class AbstractAdapterTest extends TestCase
{
    public const DB_SERVER_PORT = null;

    /**
     * @covers \Laminas\Db\Adapter\Adapter::__construct()
     */
    public function testConnection()
    {
        $this->assertInstanceOf(Adapter::class, $this->adapter);
    }

    public function testDriverDisconnectAfterQuoteWithPlatform()
    {
        $isTcpConnection = $this->isTcpConnection();

        $this->adapter->getDriver()->getConnection()->connect();

        self::assertTrue($this->adapter->getDriver()->getConnection()->isConnected());
        if ($isTcpConnection) {
            self::assertTrue($this->isConnectedTcp());
        }

        $this->adapter->getDriver()->getConnection()->disconnect();

        self::assertFalse($this->adapter->getDriver()->getConnection()->isConnected());
        if ($isTcpConnection) {
            self::assertFalse($this->isConnectedTcpAfterDisconnect());
        }

        $this->adapter->getDriver()->getConnection()->connect();

        self::assertTrue($this->adapter->getDriver()->getConnection()->isConnected());
        if ($isTcpConnection) {
            self::assertTrue($this->isConnectedTcp());
        }

        $this->adapter->getPlatform()->quoteValue('test');

        $this->adapter->getDriver()->getConnection()->disconnect();

        self::assertFalse($this->adapter->getDriver()->getConnection()->isConnected());
        if ($isTcpConnection) {
            self::assertFalse($this->isConnectedTcpAfterDisconnect());
        }
    }

    protected function isConnectedTcp(): bool
    {
        $mypid  = getmypid();
        $dbPort = static::DB_SERVER_PORT;
        $lsof   = shell_exec("lsof -i -P -n | grep $dbPort | grep $mypid");

        return $lsof !== null;
    }

    /**
     * Socket teardown and garbage collection of connections opened by other tests
     * in the same process are not instantaneous; retry briefly to avoid flaky results.
     */
    protected function isConnectedTcpAfterDisconnect(): bool
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            gc_collect_cycles();
            if (! $this->isConnectedTcp()) {
                return false;
            }
            usleep(100000);
        }

        return true;
    }

    protected function isTcpConnection(): bool
    {
        return $this->getHostname() !== 'localhost';
    }

    /** @return string|false */
    abstract protected function getHostname();
}
