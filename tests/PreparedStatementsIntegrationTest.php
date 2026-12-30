<?php

declare(strict_types=1);

namespace Nip\Database\Tests;

use Nip\Database\Adapters\MySQLi;
use Nip\Database\Adapters\PdoAdapter;
use Nip\Database\Connections\Connection;
use Nip\Database\Connections\ConnectionFactory;

/**
 * Runs the same queries with mysqli and with PDO.
 * Needs a MySQL or MariaDB server: set DB_HOST, DB_DATABASE, DB_USERNAME and DB_PASSWORD.
 */
class PreparedStatementsIntegrationTest extends AbstractTest
{
    /**
     * @dataProvider drivers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('drivers')]
    public function testParametersAreBound(string $driver, string $adapter): void
    {
        $connection = $this->connect($driver);
        self::assertInstanceOf($adapter, $connection->getAdapter());

        $name = "O'Brien \\ ? \" --";
        $insert = 'INSERT INTO db_test_users (name, score, active) VALUES (?, ?, ?)';
        self::assertSame(1, $connection->executeStatement($insert, [$name, 1.5, true]));
        self::assertEquals(1, $connection->lastInsertID());
        self::assertSame(1, $connection->executeStatement($insert, [null, 2.5, false]));

        $rows = $connection->executeQuery('SELECT * FROM db_test_users WHERE name = ?', [$name])->fetchResults();
        self::assertCount(1, $rows);
        self::assertSame($name, $rows[0]['name']);
        self::assertEquals(1.5, $rows[0]['score']);
        self::assertEquals(1, $rows[0]['active']);

        self::assertSame(2, $connection->executeQuery('SELECT * FROM db_test_users LIMIT ?', [5])->numRows());
        self::assertSame(2, $connection->executeStatement('UPDATE db_test_users SET score = ?', [9]));
        self::assertSame(2, $connection->executeStatement('DELETE FROM db_test_users'));
    }

    /**
     * @dataProvider drivers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('drivers')]
    public function testQueryBuilderGivesTheSameRowsInBothWays(string $driver): void
    {
        $connection = $this->connect($driver);
        foreach (["it's", 'two', '3'] as $name) {
            $connection->newInsert()->table('db_test_users')->data(['name' => $name, 'score' => 1])->execute();
        }

        $inner = $connection->newSelect()->cols('id')->from('db_test_users')->where('name != ?', 'two');
        $query = $connection->newSelect()->from('db_test_users')
            ->where('score = ? AND name IN ?', [1, ["it's", 'two', '3']])
            ->where('id IN ?', $inner);

        [$sql, $params] = $query->toSql();
        $rows = $connection->executeQuery($sql, $params)->fetchResults();

        self::assertSame(["it's", '3'], array_column($rows, 'name'));
        self::assertEquals($connection->execute($query)->fetchResults(), $rows);
    }

    /**
     * @dataProvider drivers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('drivers')]
    public function testErrorsAreThrownWithTheQuery(string $driver): void
    {
        $connection = $this->connect($driver);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('for query SELECT * FROM db_test_missing WHERE id = ?');
        $connection->executeQuery('SELECT * FROM db_test_missing WHERE id = ?', [1]);
    }

    /**
     * @dataProvider drivers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('drivers')]
    public function testProfilerAndMetadata(string $driver): void
    {
        $connection = $this->connect($driver);
        $adapter = $connection->getAdapter();
        $adapter->setProfiler($adapter->newProfiler()->setEnabled(true));

        $connection->executeQuery('SELECT ? + 1', [1]);
        $profiles = $adapter->getProfiler()->getProfiles();
        self::assertSame('SELECT ? + 1', reset($profiles)->query);

        $table = $connection->describeTable('db_test_users');
        self::assertSame(['id', 'name', 'score', 'active'], array_keys($table['fields']));
        self::assertTrue($table['fields']['id']['auto_increment']);
        self::assertTrue($table['indexes']['PRIMARY']['unique']);
        self::assertFalse($table['indexes']['score']['unique']);
        self::assertSame('table', $adapter->getTables()['db_test_users']['type']);
    }

    public static function drivers(): array
    {
        return ['mysqli' => ['mysql', MySQLi::class], 'pdo' => ['pdo_mysql', PdoAdapter::class]];
    }

    private function connect(string $driver): Connection
    {
        if (!getenv('DB_HOST')) {
            self::markTestSkipped('Set DB_HOST to run the tests that need a database.');
        }

        $connection = (new ConnectionFactory())->make([
            'driver' => $driver,
            'host' => getenv('DB_HOST'),
            'database' => getenv('DB_DATABASE'),
            'username' => getenv('DB_USERNAME'),
            'password' => (string) getenv('DB_PASSWORD'),
            'prefix' => '',
            'charset' => 'utf8mb4',
        ]);
        $connection->execute('DROP TABLE IF EXISTS db_test_users');
        $connection->execute(
            'CREATE TABLE db_test_users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50),'
            . ' score DOUBLE, active TINYINT(1) NOT NULL DEFAULT 1, KEY score (score))'
        );

        return $connection;
    }
}
