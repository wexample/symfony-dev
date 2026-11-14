<?php

declare(strict_types=1);

namespace Wexample\SymfonyDev\Tests\Unit\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wexample\SymfonyDev\Service\DatabaseResetService;

class DatabaseResetServiceTest extends TestCase
{
    /**
     * @param list<string> $statements filled with what the connection was asked to run
     */
    private function mysqlConnection(
        array &$statements,
        ?string $failingTable = null
    ): Connection {
        $schemaManager = $this->createStub(AbstractSchemaManager::class);
        $schemaManager->method('listTableNames')->willReturn(['a', 'b', DatabaseResetService::MIGRATIONS_TABLE]);

        $connection = $this->createStub(Connection::class);
        $connection->method('createSchemaManager')->willReturn($schemaManager);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('quoteSingleIdentifier')->willReturnCallback(static fn (string $name): string => '`'.$name.'`');
        $connection->method('executeStatement')->willReturnCallback(
            static function (string $sql) use (&$statements, $failingTable): int {
                $statements[] = $sql;

                if (null !== $failingTable && str_contains($sql, '`'.$failingTable.'`')) {
                    throw new RuntimeException('locked');
                }

                return 0;
            }
        );

        return $connection;
    }

    public function testMysqlTablesAreTruncatedWithTheKeysLiftedAroundThem(): void
    {
        $statements = [];

        (new DatabaseResetService($this->mysqlConnection($statements)))->truncateAll();

        $this->assertSame([
            'SET FOREIGN_KEY_CHECKS = 0',
            'TRUNCATE TABLE `a`',
            'TRUNCATE TABLE `b`',
            'SET FOREIGN_KEY_CHECKS = 1',
        ], $statements);
    }

    public function testTheKeysAreCheckedAgainWhenATruncateFails(): void
    {
        $statements = [];

        try {
            (new DatabaseResetService($this->mysqlConnection($statements, 'a')))->truncateAll();
            $this->fail('The failure is not swallowed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('locked', $exception->getMessage());
        }

        $this->assertSame('SET FOREIGN_KEY_CHECKS = 1', end($statements));
        $this->assertNotContains('TRUNCATE TABLE `b`', $statements);
    }
}
