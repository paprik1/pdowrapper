<?php

declare(strict_types=1);

namespace Pprk\Pdowrap;

use PDO;
use PDOStatement;

class Database {

    private PDO $_db;
    private int $_count = 0;

    public function __construct(
        string $dbname,
        string $dbusername,
        string $dbpass,
        ?string $host = null,
        int $port = 3306,
        ?string $socket = null,
        array $options = []
    ) {

        if ($dbname === '') throw new \InvalidArgumentException('Database name cannot be empty.');

        foreach ([$dbname, $host, $socket] as $value) {

            if ($value !== null && (str_contains($value, ';') || str_contains($value, "\0"))) {
                throw new \InvalidArgumentException('Invalid DSN component.');
            }
        }

        if ($host !== null) {

            if ($host === '') throw new \InvalidArgumentException('Host cannot be empty.');

            if ($port < 1 || $port > 65535) throw new \InvalidArgumentException('Invalid port number.');

            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbname);

        } else {

            if ($socket === null || $socket === '') {
                throw new \InvalidArgumentException(
                    'A socket path is required when host is not specified.'
                );
            }

            $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $dbname);
        }

        $defaults = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        $this->_db = new PDO($dsn, $dbusername, $dbpass, array_replace($defaults, $options));
    }

    public function prepare(string $sql): PDOStatement|false {
        return $this->_db->prepare($sql);
    }

    // execute() is intended for statements where affected-row counts are meaningful (INSERT, UPDATE, DELETE)
    public function execute(string $sql, array $values = []): int {

        $stmt = $this->run($sql, $values);

        try {
            return $this->_count = $stmt->rowCount();
        } finally {
            $stmt->closeCursor();
        }
    }

    // Returns the affected row count from the most recent successful execute() call
    public function getCount(): int {
        return $this->_count;
    }

    public function getRow(string $sql, array $values = [], int $fetchStyle = PDO::FETCH_DEFAULT): mixed {

        $stmt = $this->run($sql, $values);

        try {
            return $stmt->fetch($fetchStyle);
        } finally {
            $stmt->closeCursor();
        }
    }

    public function getRows(string $sql, array $values = [], int $fetchStyle = PDO::FETCH_DEFAULT): array {

        $stmt = $this->run($sql, $values);

        try {
            return $stmt->fetchAll($fetchStyle);
        } finally {
            $stmt->closeCursor();
        }
    }

    // Returns an open PDOStatement; the caller is responsible for closing the cursor
    public function selectRows(string $sql, array $values = []): PDOStatement {
        return $this->run($sql, $values);
    }

    public function getLastID(): int {
        return (int) $this->_db->lastInsertId();
    }

    public function getValue(string $sql, array $values = []): mixed {

        $stmt = $this->run($sql, $values);

        try {
            return $stmt->fetchColumn();
        } finally {
            $stmt->closeCursor();
        }
    }

    public function setAttribute(int $attribute, mixed $value): bool {
        return $this->_db->setAttribute($attribute, $value);
    }

    public function beginTransaction(): bool {
        return $this->_db->beginTransaction();
    }

    public function commit(): bool {
        return $this->_db->commit();
    }

    public function rollBack(): bool {
        return $this->_db->rollBack();
    }

    public function inTransaction(): bool {
        return $this->_db->inTransaction();
    }

    private function run(string $sql, array $values = []): PDOStatement {

        $stmt = $this->_db->prepare($sql);

        if ($stmt === false) throw new \RuntimeException('Failed to prepare SQL statement.');

        if ( ! $stmt->execute($values)) throw new \RuntimeException('Failed to execute SQL statement.');

        return $stmt;
    }
}
