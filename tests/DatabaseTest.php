<?php

declare(strict_types=1);

namespace Pprk\Pdowrap\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pprk\Pdowrap\Database;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

class DatabaseTest extends TestCase {

    public function testEmptyDatabaseNameThrowsException(): void {

        $this->expectException(InvalidArgumentException::class);

        new Database('', 'username', 'password', 'localhost');
    }

    #[DataProvider('invalidDsnComponents')]
    public function testInvalidDsnComponentThrowsException(string $dbname, ?string $host, ?string $socket): void {

        $this->expectException(InvalidArgumentException::class);

        new Database($dbname, 'username', 'password', $host, 3306, $socket);
    }

    public static function invalidDsnComponents(): array {
        return [
            'semicolon in database name'    => ['test;database', 'localhost', null],
            'null byte in database name'    => ["test\0database", 'localhost', null],
            'semicolon in host'             => ['test', 'local;host', null],
            'null byte in host'             => ['test', "local\0host", null],
            'semicolon in socket'           => ['test', null, '/tmp/mysql;socket'],
            'null byte in socket'           => ['test', null, "/tmp/mysql\0socket"],
        ];
    }

    public function testEmptyHostThrowsException(): void {

        $this->expectException(InvalidArgumentException::class);

        new Database('test', 'username', 'password', '');
    }

    #[DataProvider('invalidPorts')]
    public function testInvalidPortThrowsException(int $port): void {

        $this->expectException(InvalidArgumentException::class);

        new Database('test', 'username', 'password', 'localhost', $port);
    }

    public static function invalidPorts(): array {
        return [
            'port zero' => [0],
            'negative port' => [-1],
            'port above maximum' => [65536],
        ];
    }

    public function testMissingSocketThrowsException(): void {

        $this->expectException(InvalidArgumentException::class);

        new Database('test', 'username', 'password');
    }

    public function testEmptySocketThrowsException(): void {

        $this->expectException(InvalidArgumentException::class);

        new Database('test', 'username', 'password', null, 3306, '');
    }

    private function connectToDatabase(array $options = []): Database {

        $dbname = getenv('DB_NAME');
        $dbuser = getenv('DB_USER');
        $dbpass = getenv('DB_PASS');
        $host   = getenv('DB_HOST');
        $port   = getenv('DB_PORT');

        if ($dbname === false || $dbuser === false || $dbpass === false || $host === false) throw new RuntimeException('Database environment variables are missing.');

        return new Database(
            $dbname,
            $dbuser,
            $dbpass,
            $host,
            $port === false ? 3306 : (int) $port,
            null,
            $options
        );
    }

    public function testDatabaseConnectionCanBeEstablished(): void {

        $db = $this->connectToDatabase();

        $this->assertInstanceOf(Database::class, $db);
    }

    private function createTestTable(Database $db): void {

        $db->execute('DROP TABLE IF EXISTS pdowrapper_test');

        $db->execute('
            CREATE TABLE pdowrapper_test (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(150) NOT NULL
            ) ENGINE=InnoDB'
        );

        $db->execute('INSERT INTO pdowrapper_test (name, email) VALUES (?, ?)', ['Alice', 'alice@example.com']);
        $db->execute('INSERT INTO pdowrapper_test (name, email) VALUES (?, ?)', ['Bob', 'bob@example.com']);
    }

    public function testGetRowReturnsSingleRow(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE name = ?', ['Alice']);

        $this->assertIsArray($row);
        $this->assertSame('Alice', $row['name']);
        $this->assertSame('alice@example.com', $row['email']);
    }

    public function testGetRowsReturnsAllRows(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $rows = $db->getRows('SELECT * FROM pdowrapper_test ORDER BY id');

        $this->assertCount(2, $rows);
        $this->assertSame('Alice', $rows[0]['name']);
        $this->assertSame('Bob', $rows[1]['name']);
    }

    public function testGetValueReturnsFirstColumn(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $value = $db->getValue('SELECT email FROM pdowrapper_test WHERE name = ?', ['Alice']);

        $this->assertSame('alice@example.com', $value);
    }

    public function testGetRowReturnsFalseWhenNoRowsMatch(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE name = ?', ['Charlie']);

        $this->assertFalse($row);
    }

    public function testGetRowsReturnsEmptyArrayWhenNoRowsMatch(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $rows = $db->getRows('SELECT * FROM pdowrapper_test WHERE name = ?', ['Charlie']);

        $this->assertSame([], $rows);
    }

    public function testGetValueReturnsFalseWhenNoRowsMatch(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $value = $db->getValue('SELECT email FROM pdowrapper_test WHERE name = ?', ['Charlie']);

        $this->assertFalse($value);
    }

    public function testExecuteReturnsAffectedRowCount(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $count = $db->execute(
            'UPDATE pdowrapper_test SET email = ? WHERE name = ?',
            ['alice.new@example.com', 'Alice']
        );

        $this->assertSame(1, $count);
        $this->assertSame(1, $db->getCount());
    }

    public function testExecuteReturnsZeroWhenNoRowsAreAffected(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $count = $db->execute('UPDATE pdowrapper_test SET email = ? WHERE name = ?', ['unknown@example.com', 'Charlie']);

        $this->assertSame(0, $count);
        $this->assertSame(0, $db->getCount());
    }

    public function testGetCountTracksMostRecentExecuteCall(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $db->execute('UPDATE pdowrapper_test SET email = ? WHERE name = ?', ['alice.updated@example.com', 'Alice']);

        $this->assertSame(1, $db->getCount());

        $db->execute('UPDATE pdowrapper_test SET email = ? WHERE name = ?', ['unknown@example.com', 'Charlie']);

        $this->assertSame(0, $db->getCount());
    }

    public function testGetLastIDReturnsLastInsertedID(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $db->execute('INSERT INTO pdowrapper_test (name, email) VALUES (?, ?)', ['Charlie', 'charlie@example.com']);

        $id = $db->getLastID();

        $this->assertGreaterThan(0, $id);

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE id = ?', [$id]);

        $this->assertSame('Charlie', $row['name']);
        $this->assertSame('charlie@example.com', $row['email']);
    }

    public function testPrepareReturnsPDOStatement(): void {

        $db = $this->connectToDatabase();

        $stmt = $db->prepare('SELECT 1');

        $this->assertInstanceOf(PDOStatement::class, $stmt);
    }

    public function testPreparedStatementCanBeExecutedManually(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $stmt = $db->prepare('SELECT * FROM pdowrapper_test WHERE name = ?');

        $this->assertInstanceOf(PDOStatement::class, $stmt);

        $stmt->bindValue(1, 'Alice');

        $this->assertTrue($stmt->execute());

        $row = $stmt->fetch();

        $this->assertSame('Alice', $row['name']);

        $stmt->closeCursor();
    }

    public function testSelectRowsReturnsPDOStatement(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $stmt = $db->selectRows('SELECT * FROM pdowrapper_test ORDER BY id');

        $this->assertInstanceOf(PDOStatement::class, $stmt);

        $rows = $stmt->fetchAll();

        $this->assertCount(2, $rows);
        $this->assertSame('Alice', $rows[0]['name']);
        $this->assertSame('Bob', $rows[1]['name']);

        $stmt->closeCursor();
    }

    public function testSelectRowsCanFetchRowsIndividually(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $stmt = $db->selectRows('SELECT * FROM pdowrapper_test ORDER BY id');

        $this->assertSame('Alice', $stmt->fetch()['name']);
        $this->assertSame('Bob', $stmt->fetch()['name']);
        $this->assertFalse($stmt->fetch());

        $stmt->closeCursor();
    }

    public function testTransactionCanBeStartedAndRolledBack(): void {

        $db = $this->connectToDatabase();

        $this->assertFalse($db->inTransaction());

        $this->assertTrue($db->beginTransaction());

        $this->assertTrue($db->inTransaction());

        $this->assertTrue($db->rollBack());

        $this->assertFalse($db->inTransaction());
    }

    public function testTransactionCanBeCommitted(): void {

        $db = $this->connectToDatabase();

        $this->assertTrue($db->beginTransaction());

        $this->assertTrue($db->inTransaction());

        $this->assertTrue($db->commit());

        $this->assertFalse($db->inTransaction());
    }

    public function testRollbackDiscardsDatabaseChanges(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $this->assertTrue($db->beginTransaction());

        $db->execute('INSERT INTO pdowrapper_test (name, email) VALUES (?, ?)', ['Charlie', 'charlie@example.com']);

        $this->assertTrue($db->rollBack());

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE name = ?', ['Charlie']);

        $this->assertFalse($row);
    }

    public function testCommitPersistsDatabaseChanges(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $this->assertTrue($db->beginTransaction());

        $db->execute('INSERT INTO pdowrapper_test (name, email) VALUES (?, ?)', ['Charlie', 'charlie@example.com']);

        $this->assertTrue($db->commit());

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE name = ?', ['Charlie']);

        $this->assertIsArray($row);
        $this->assertSame('charlie@example.com', $row['email']);
    }

    public function testSetAttributeChangesPDOAttribute(): void {

        $db = $this->connectToDatabase();

        $this->assertTrue($db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_NUM));

        $row = $db->getRow('SELECT 1 AS value');

        $this->assertSame([1], $row);
    }

    public function testGetRowSupportsCustomFetchStyle(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $row = $db->getRow('SELECT * FROM pdowrapper_test WHERE name = ?', ['Alice'], PDO::FETCH_NUM);

        $this->assertIsArray($row);
        $this->assertIsInt($row[0]);
        $this->assertGreaterThan(0, $row[0]);
        $this->assertSame('Alice', $row[1]);
    }

    public function testGetRowsSupportsCustomFetchStyle(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $rows = $db->getRows('SELECT * FROM pdowrapper_test ORDER BY id', [], PDO::FETCH_NUM);

        $this->assertCount(2, $rows);
        $this->assertSame('Alice', $rows[0][1]);
        $this->assertSame('Bob', $rows[1][1]);
        $this->assertIsInt($rows[0][0]);
        $this->assertGreaterThan(0, $rows[0][0]);
        $this->assertIsInt($rows[1][0]);
        $this->assertGreaterThan(0, $rows[1][0]);
    }

    public function testGetValueReturnsFirstColumnOfFirstRow(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $value = $db->getValue('SELECT name, email FROM pdowrapper_test ORDER BY id');

        $this->assertSame('Alice', $value);
    }

    public function testQueriesCanRunSequentially(): void {

        $db = $this->connectToDatabase();

        $first = $db->getRow('SELECT 1 AS value');

        $second = $db->getRow('SELECT 2 AS value');

        $this->assertSame(1, $first['value']);
        $this->assertSame(2, $second['value']);
    }

    public function testExecutePropagatesPDOException(): void {

        $db = $this->connectToDatabase();

        $this->createTestTable($db);

        $id = $db->getValue('SELECT id FROM pdowrapper_test WHERE name = ?', ['Alice']);

        $this->expectException(PDOException::class);

        $db->execute(
            'INSERT INTO pdowrapper_test (id, name, email) VALUES (?, ?, ?)',
            [$id, 'Charlie', 'charlie@example.com']
        );
    }

    public function testConstructorOptionsOverrideDefaults(): void {

        $db = $this->connectToDatabase([PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM]);

        $row = $db->getRow('SELECT 1 AS value');

        $this->assertSame([1], $row);
    }

    public function testConstructorUsesDefaultFetchMode(): void {

        $db = $this->connectToDatabase();

        $row = $db->getRow('SELECT 1 AS value');

        $this->assertSame(['value' => 1], $row);
    }

    public function testPrepareReturnsFalseInSilentMode(): void {

        $db = $this->connectToDatabase([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);

        $stmt = $db->prepare('SELECT * FROM nonexistent_table');

        $this->assertFalse($stmt);
    }

    public function testRunThrowsRuntimeExceptionWhenPrepareFails(): void {

        $db = $this->connectToDatabase([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to prepare SQL statement.');

        $db->execute('SELECT * FROM nonexistent_table');
    }

    public function testRunThrowsRuntimeExceptionWhenExecuteFails(): void {

        $db = $this->connectToDatabase([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);

        $db->execute('DROP TABLE IF EXISTS pdowrapper_silent_test');

        $db->execute('CREATE TABLE pdowrapper_silent_test (id INT PRIMARY KEY)');

        $db->execute('INSERT INTO pdowrapper_silent_test (id) VALUES (?)', [1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to execute SQL statement.');

        $db->execute('INSERT INTO pdowrapper_silent_test (id) VALUES (?)', [1]);
    }

    public function testDatabaseConnectionCanBeEstablishedUsingSocket(): void {

        $db = new Database(
            getenv('DB_NAME'),
            getenv('DB_USER'),
            getenv('DB_PASS'),
            null,
            3306,
            '/run/mariadb/mariadb.sock'
        );

        $this->assertInstanceOf(Database::class, $db);

        $value = $db->getValue('SELECT 1');

        $this->assertSame(1, $value);
    }
}
