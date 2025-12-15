<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\PHPUnit;

use PhpSqlSnapshot\PHPUnit\SqlAssertionTrait;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

class SqlAssertionTraitTest extends TestCase
{
    use SqlAssertionTrait;

    public function testMySqlSelectWithReorderedColumns(): void
    {
        $expected = 'SELECT id, name, email FROM users';
        $actual = 'SELECT email, name, id FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlWhereClauseWithReorderedConditions(): void
    {
        $expected = "SELECT * FROM users WHERE active = 1 AND role = 'admin'";
        $actual = "SELECT * FROM users WHERE role = 'admin' AND active = 1";

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlWithDifferentWhitespace(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = 'SELECT   id   FROM   users   WHERE   active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlWithNewlines(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = "SELECT id\nFROM users\nWHERE active = 1";

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlComplexWhereClause(): void
    {
        $expected = "SELECT id, name FROM users WHERE active = 1 AND role = 'admin' AND age > 18";
        $actual = "SELECT name, id FROM users WHERE role = 'admin' AND age > 18 AND active = 1";

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlFailsOnDifferentValues(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/Value mismatch/');

        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = 'SELECT id FROM users WHERE active = 0';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlFailsOnDifferentColumns(): void
    {
        $this->expectException(AssertionFailedError::class);

        $expected = 'SELECT id, name FROM users';
        $actual = 'SELECT id, email FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlWithCustomMessage(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/Custom error message/');

        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = 'SELECT id FROM users WHERE active = 0';

        $this->assertMySqlEquals($expected, $actual, 'Custom error message');
    }

    public function testAssertSqlEqualsWithMysql(): void
    {
        $expected = 'SELECT id, name FROM users WHERE active = 1';
        $actual = 'SELECT name, id FROM users WHERE active = 1';

        $this->assertSqlEquals($expected, $actual, 'mysql');
    }

    public function testMySqlWithFromAlias(): void
    {
        $expected = 'SELECT u.id, u.name FROM users AS u WHERE u.active = 1';
        $actual = 'SELECT u.name, u.id FROM users u WHERE u.active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMySqlWithMultipleTables(): void
    {
        $expected = 'SELECT u.id, p.title FROM users u, posts p WHERE u.id = p.user_id';
        $actual = 'SELECT p.title, u.id FROM users u, posts p WHERE p.user_id = u.id';

        $this->assertMySqlEquals($expected, $actual);
    }
}
