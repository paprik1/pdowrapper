# PDO Wrapper

A lightweight PDO wrapper for PHP.

## Requirements

- PHP 8.2+
- PDO MySQL driver
- MySQL or MariaDB

## Installation

```bash
composer require pprk/pdo-wrapper
```

## Usage

```php
use Pprk\Pdowrap\Database;

$db = new Database(
    dbname: 'my_database',
    dbusername: 'my_user',
    dbpass: 'my_password',
    host: '127.0.0.1'
);

// Fetch a single row
$user = $db->getRow('SELECT * FROM users WHERE id = ?', [1]);

// Fetch multiple rows
$users = $db->getRows('SELECT * FROM users');

// Execute a statement
$db->execute('INSERT INTO users (name) VALUES (?)',['John']);

// Get last inserted ID
$id = $db->getLastID();
```

## License

MIT
