# PHP SQL Snapshot

PHPUnit extension for semantic SQL query testing using AST (Abstract Syntax Tree) comparison. Test SQL queries by their meaning, not their formatting.

## The Problem

Traditional SQL testing using string comparison fails when queries are semantically identical but formatted differently:

```php
// These queries are semantically identical
$expected = "SELECT id, name FROM users WHERE active = 1 AND role = 'admin'";
$actual   = "SELECT name, id FROM users WHERE role = 'admin' AND active = 1";

// String comparison fails!
$this->assertEquals($expected, $actual); // FAILS
```

## The Solution

This library parses SQL queries into AST and compares them semantically, ignoring:

- Column order in SELECT clauses
- Condition order in WHERE clauses (within AND groups)
- Whitespace and formatting differences
- Quote styles around identifiers

```php
use PhpSqlSnapshot\PHPUnit\SqlAssertionTrait;

class MyDatabaseTest extends TestCase
{
    use SqlAssertionTrait;

    public function testQueryGeneration(): void
    {
        $expected = "SELECT id, name FROM users WHERE active = 1 AND role = 'admin'";
        $actual = "SELECT name, id FROM users WHERE role = 'admin' AND active = 1";

        // AST comparison succeeds!
        $this->assertMySqlEquals($expected, $actual);
    }
}
```

## Features

- **Database Agnostic**: Supports MySQL and PostgreSQL
- **Order Independent**: Ignores column and condition ordering
- **Format Independent**: Ignores whitespace, newlines, and formatting
- **Type Safe**: Strongly typed PHP 8.1+ API
- **PHPUnit Native**: Works seamlessly with PHPUnit assertions
- **Clear Error Messages**: Detailed diff output when queries don't match

## ⚠️ Security Warning

**This library is designed for TESTING PURPOSES ONLY.**

- **DO NOT** use it to validate or sanitize user input in production code
- **DO NOT** use it as a SQL injection防 prevention mechanism
- **DO NOT** pass untrusted user input directly to the parsers

This library parses SQL queries for comparison in automated tests. It is not designed for security-critical operations.

## Requirements

- PHP 8.2 or higher (tested on 8.2, 8.3, 8.4, 8.5)
- PHPUnit 10.0 or higher
- For PostgreSQL support: `pg_query` PHP extension

## Installation

Install via Composer:

```bash
composer require --dev php-sql-snapshot/php-sql-snapshot
```

### PostgreSQL Support

For PostgreSQL support, you need to install the `pg_query` PHP extension:

```bash
# Install system dependencies
# Ubuntu/Debian
sudo apt-get install libprotobuf-c-dev git make gcc

# macOS (with Homebrew)
brew install protobuf-c

# Clone and build pg_query extension
git clone https://github.com/flow-php/pg-query-ext.git
cd pg-query-ext/src/extension/pg-query-ext
make build
sudo make install

# Enable the extension in php.ini
echo "extension=pg_query.so" >> /path/to/php.ini
```

For more information, see: https://github.com/flow-php/pg-query-ext

## Usage

### Basic Usage

```php
<?php
use PHPUnit\Framework\TestCase;
use PhpSqlSnapshot\PHPUnit\SqlAssertionTrait;

class MyDatabaseTest extends TestCase
{
    use SqlAssertionTrait;

    public function testMySqlQuery(): void
    {
        $expected = "SELECT id, name FROM users WHERE active = 1";
        $actual = "SELECT name, id FROM users WHERE active = 1";

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testPostgreSqlQuery(): void
    {
        $expected = "SELECT id, name FROM users WHERE active = true";
        $actual = "SELECT name, id FROM users WHERE active = true";

        $this->assertPostgreSqlEquals($expected, $actual);
    }

    public function testWithCustomMessage(): void
    {
        $expected = "SELECT * FROM users";
        $actual = "SELECT id, name FROM users";

        $this->assertMySqlEquals(
            $expected,
            $actual,
            'Query generation failed for user list'
        );
    }
}
```

### Available Assertions

#### `assertSqlEquals(string $expected, string $actual, string $databaseType, string $message = '')`

Generic SQL assertion that requires specifying the database type:

```php
$this->assertSqlEquals($expected, $actual, 'mysql');
$this->assertSqlEquals($expected, $actual, 'postgresql');
```

#### `assertMySqlEquals(string $expected, string $actual, string $message = '')`

MySQL-specific assertion:

```php
$this->assertMySqlEquals($expected, $actual);
$this->assertMySqlEquals($expected, $actual, 'Custom failure message');
```

#### `assertPostgreSqlEquals(string $expected, string $actual, string $message = '')`

PostgreSQL-specific assertion:

```php
$this->assertPostgreSqlEquals($expected, $actual);
$this->assertPostgreSqlEquals($expected, $actual, 'Custom failure message');
```

## What Gets Normalized?

The library normalizes the following aspects of SQL queries:

### 1. SELECT Clause Ordering

```php
// These are considered equal
"SELECT id, name, email FROM users"
"SELECT email, id, name FROM users"
```

### 2. WHERE Clause Condition Ordering (within AND groups)

```php
// These are considered equal
"SELECT * FROM users WHERE active = 1 AND role = 'admin' AND age > 18"
"SELECT * FROM users WHERE role = 'admin' AND age > 18 AND active = 1"
```

### 3. Whitespace and Formatting

```php
// These are considered equal
"SELECT id FROM users WHERE active = 1"
"SELECT   id   FROM   users   WHERE   active = 1"
"SELECT id\nFROM users\nWHERE active = 1"
```

### 4. Identifier Quoting

```php
// These are considered equal
"SELECT id FROM users"
"SELECT `id` FROM `users`"
"SELECT \"id\" FROM \"users\""
```

### Important Notes

- **OR Logic**: The library preserves OR precedence. Conditions separated by OR are NOT reordered.
- **JOIN Clauses**: Currently, JOIN order is preserved (not normalized).
- **Subqueries**: Subqueries are compared recursively with the same normalization rules.

## Complex Examples

### Multi-Condition Queries

```php
// These queries are considered equal
$expected = "SELECT u.id, u.name, u.email
             FROM users u
             WHERE u.active = 1
             AND u.age >= 18
             AND u.role = 'admin'
             ORDER BY u.name ASC";

$actual = "SELECT u.email, u.id, u.name
           FROM users u
           WHERE u.role = 'admin'
           AND u.active = 1
           AND u.age >= 18
           ORDER BY u.name";

$this->assertMySqlEquals($expected, $actual); // ✅ PASSES
```

### Queries with Functions

```php
// Aggregate functions - column order doesn't matter
$expected = "SELECT COUNT(*), MAX(age), MIN(age), AVG(score) FROM users";
$actual   = "SELECT AVG(score), MIN(age), MAX(age), COUNT(*) FROM users";

$this->assertMySqlEquals($expected, $actual); // ✅ PASSES
```

### Complex WHERE with AND/OR

```php
// AND conditions are reordered, but OR conditions are preserved
$expected = "SELECT id FROM users
             WHERE active = 1
             AND (role = 'admin' OR role = 'editor')";

$actual = "SELECT id FROM users
           WHERE (role = 'admin' OR role = 'editor')
           AND active = 1";

$this->assertMySqlEquals($expected, $actual); // ✅ PASSES
```

### Queries That Should Fail

```php
// Different values - should NOT match
$expected = "SELECT id FROM users WHERE age > 18";
$actual   = "SELECT id FROM users WHERE age > 21";

$this->assertMySqlEquals($expected, $actual); // ❌ FAILS with clear diff
```

## Error Messages

When queries don't match, you get detailed error messages:

```
Failed asserting that two SQL queries are semantically equal.

Expected SQL:
  SELECT id, name FROM users WHERE active = 1

Actual SQL:
  SELECT id, name FROM users WHERE active = 2

Differences:
  1. [root.where[0].children[1].value] Value mismatch: expected "1", got "2"
```

## Limitations

Current limitations (may be addressed in future versions):

- **OR Condition Ordering**: Conditions within OR clauses are NOT reordered (by design, as OR precedence matters)
- **GROUP BY Ordering**: GROUP BY column order is preserved (not normalized)
- **Complex Expressions**: Very complex expressions may not normalize perfectly
- **Database-Specific Syntax**: Each parser supports only its database's syntax
- **JOIN Normalization**: JOIN order is not currently normalized
- **Function Calls**: Function call normalization is basic
- **Subquery Handling**: Subqueries have limited normalization support

## Architecture

The library uses a hybrid approach:

- **MySQL**: Uses `greenlion/php-sql-parser` (pure PHP, no extensions required)
- **PostgreSQL**: Uses `flow-php/pg-query` (requires `pg_query` C extension)

Both parsers are wrapped to provide a unified AST format, which is then normalized and compared.

## Development

### Running Tests

```bash
composer install
vendor/bin/phpunit
```

**Note**: PostgreSQL tests require the `pg_query` extension. Without it, 47 PostgreSQL tests will be skipped, but MySQL tests (105 tests) will run successfully.

To install `pg_query` for local development:

```bash
# Install system dependencies
# Ubuntu/Debian
sudo apt-get install libprotobuf-c-dev git make gcc

# macOS (with Homebrew)
brew install protobuf-c

# Clone and build pg_query extension
git clone https://github.com/flow-php/pg-query-ext.git
cd pg-query-ext/src/extension/pg-query-ext
make build
sudo make install

# Enable the extension
echo "extension=pg_query.so" >> $(php --ini | grep "Scan for additional" | sed -e "s|.*:\s*||")/pg_query.ini
```

### CI/CD

The GitHub Actions workflow runs tests in a matrix configuration:

- **PHP 8.2, 8.3, 8.4, 8.5** × **without pg_query**: MySQL tests only (105 tests, 47 skipped)
- **PHP 8.2, 8.3, 8.4, 8.5** × **with pg_query**: Full test suite including PostgreSQL tests (152 tests, 0 skipped)

This ensures both scenarios are thoroughly tested across all supported PHP versions: with and without the optional PostgreSQL extension.

**Total CI jobs**: 8 (4 PHP versions × 2 configurations) + PHPStan + PHP CS Fixer = 10 jobs

### Project Structure

```
php-sql-snapshot/
├── src/
│   ├── Parser/           # SQL parsers
│   ├── Normalizer/       # AST normalization
│   ├── Comparator/       # AST comparison
│   ├── PHPUnit/          # PHPUnit integration
│   └── Exception/        # Exception classes
└── tests/                # Unit tests
```

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## License

MIT License

## Credits

This library uses:
- [greenlion/php-sql-parser](https://github.com/greenlion/PHP-SQL-Parser) for MySQL parsing
- [flow-php/pg-query](https://packagist.org/packages/flow-php/pg-query) for PostgreSQL parsing
- [PHPUnit](https://phpunit.de/) for testing framework integration

## Related Projects

- [Jest Snapshot Testing](https://jestjs.io/docs/snapshot-testing) - Inspiration for snapshot testing approach
- [General SQL Parser](https://www.sqlparser.com/) - Commercial SQL parser with AST support
