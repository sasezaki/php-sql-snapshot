<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Integration;

use PhpSqlSnapshot\PHPUnit\SqlAssertionTrait;
use PHPUnit\Framework\TestCase;

class ComplexQueryTest extends TestCase
{
    use SqlAssertionTrait;

    // Complex WHERE clauses
    public function testComplexWhereWithMultipleAnds(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1 AND role = "admin" AND age > 18 AND country = "US"';
        $actual = 'SELECT id FROM users WHERE country = "US" AND active = 1 AND age > 18 AND role = "admin"';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexWhereWithMixedAndOr(): void
    {
        $expected = 'SELECT id FROM users WHERE (role = "admin" OR role = "editor") AND active = 1';
        $actual = 'SELECT id FROM users WHERE active = 1 AND (role = "admin" OR role = "editor")';

        // Note: OR conditions are preserved in order, but AND conditions can be reordered
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexWhereWithNestedConditions(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1 AND role = "admin" AND age > 18';
        $actual = 'SELECT id FROM users WHERE age > 18 AND role = "admin" AND active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexWhereWithMultipleOperators(): void
    {
        $expected = 'SELECT id FROM users WHERE age >= 18 AND age <= 65 AND score > 50.0';
        $actual = 'SELECT id FROM users WHERE score > 50.0 AND age >= 18 AND age <= 65';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Complex SELECT clauses
    public function testComplexSelectWithManyColumns(): void
    {
        $expected = 'SELECT id, name, email, age, role, department, country, city, phone, address FROM users';
        $actual = 'SELECT address, phone, city, country, department, role, age, email, name, id FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexSelectWithFunctions(): void
    {
        $expected = 'SELECT COUNT(*), MAX(age), MIN(age), AVG(score) FROM users';
        $actual = 'SELECT AVG(score), MIN(age), MAX(age), COUNT(*) FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexSelectWithAliases(): void
    {
        $expected = 'SELECT id AS user_id, name AS user_name, email AS user_email FROM users';
        $actual = 'SELECT email AS user_email, id AS user_id, name AS user_name FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Complex GROUP BY and HAVING
    public function testComplexGroupByWithMultipleColumns(): void
    {
        $expected = 'SELECT role, department, COUNT(*) FROM users GROUP BY role, department';
        $actual = 'SELECT COUNT(*), department, role FROM users GROUP BY role, department';

        // Note: SELECT columns are normalized, but GROUP BY order is preserved
        $this->assertMySqlEquals($expected, $actual);
    }

    // Complex ORDER BY
    public function testComplexOrderByWithMultipleColumns(): void
    {
        $expected = 'SELECT id FROM users ORDER BY role ASC, age DESC, name ASC';
        $actual = 'SELECT id FROM users ORDER BY role, age DESC, name';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Whitespace and formatting variations
    public function testComplexQueryWithVariousWhitespace(): void
    {
        $expected = 'SELECT id, name FROM users WHERE active = 1 AND role = "admin" ORDER BY name';
        $actual = "SELECT   id,\n  name\nFROM\n  users\nWHERE\n  active = 1\n  AND role = \"admin\"\nORDER BY\n  name";

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testComplexQueryWithTabs(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = "SELECT\tid\tFROM\tusers\tWHERE\tactive = 1";

        $this->assertMySqlEquals($expected, $actual);
    }

    // Quote style variations
    public function testComplexQueryWithDifferentQuotes(): void
    {
        $expected = 'SELECT `id`, `name` FROM `users` WHERE `role` = "admin"';
        $actual = 'SELECT id, name FROM users WHERE role = "admin"';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Real-world scenarios
    public function testRealWorldUserQuery(): void
    {
        $expected = 'SELECT u.id, u.name, u.email FROM users u WHERE u.active = 1 AND u.role IN ("admin", "editor") AND u.age >= 18 ORDER BY u.name ASC LIMIT 50';
        $actual = 'SELECT u.email, u.id, u.name FROM users u WHERE u.age >= 18 AND u.role IN ("admin", "editor") AND u.active = 1 ORDER BY u.name LIMIT 50';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testRealWorldReportQuery(): void
    {
        $expected = 'SELECT role, COUNT(*) as total, AVG(age) as avg_age FROM users WHERE active = 1 GROUP BY role ORDER BY total DESC';
        $actual = 'SELECT AVG(age) as avg_age, COUNT(*) as total, role FROM users WHERE active = 1 GROUP BY role ORDER BY total DESC';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testRealWorldSearchQuery(): void
    {
        $expected = 'SELECT id, name FROM users WHERE (name LIKE "%john%" OR email LIKE "%john%") AND active = 1 ORDER BY name LIMIT 20';
        $actual = 'SELECT name, id FROM users WHERE active = 1 AND (name LIKE "%john%" OR email LIKE "%john%") ORDER BY name LIMIT 20';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Numeric and string literals
    public function testComplexQueryWithVariousLiterals(): void
    {
        $expected = 'SELECT id FROM users WHERE age = 25 AND score = 98.5 AND active = 1 AND name = "John Doe"';
        $actual = 'SELECT id FROM users WHERE name = "John Doe" AND active = 1 AND score = 98.5 AND age = 25';

        $this->assertMySqlEquals($expected, $actual);
    }

    // NULL checks
    public function testComplexQueryWithNullChecks(): void
    {
        $expected = 'SELECT id FROM users WHERE deleted_at IS NULL AND banned_at IS NULL AND active = 1';
        $actual = 'SELECT id FROM users WHERE active = 1 AND banned_at IS NULL AND deleted_at IS NULL';

        $this->assertMySqlEquals($expected, $actual);
    }

    // BETWEEN operator
    public function testComplexQueryWithBetween(): void
    {
        $expected = 'SELECT id FROM users WHERE age BETWEEN 18 AND 65 AND active = 1';
        $actual = 'SELECT id FROM users WHERE active = 1 AND age BETWEEN 18 AND 65';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Multiple tables (implicit JOIN)
    public function testComplexQueryWithMultipleTables(): void
    {
        $expected = 'SELECT u.id, p.title FROM users u, posts p WHERE u.id = p.user_id AND u.active = 1';
        $actual = 'SELECT p.title, u.id FROM users u, posts p WHERE p.user_id = u.id AND u.active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    // Error detection: Different queries should not match
    public function testDifferentQueriesShouldNotMatch(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1';
        $actual = 'SELECT id FROM users WHERE active = 0';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testDifferentTablesShouldNotMatch(): void
    {
        $expected = 'SELECT id FROM users';
        $actual = 'SELECT id FROM posts';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testDifferentColumnsShouldNotMatch(): void
    {
        $expected = 'SELECT id, name FROM users';
        $actual = 'SELECT id, email FROM users';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testDifferentOperatorsShouldNotMatch(): void
    {
        $expected = 'SELECT id FROM users WHERE age > 18';
        $actual = 'SELECT id FROM users WHERE age < 18';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    // UNION queries
    public function testSimpleUnionWithReorderedColumns(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionAllWithReorderedColumns(): void
    {
        $expected = 'SELECT id, name FROM users UNION ALL SELECT id, name FROM admins';
        $actual = 'SELECT name, id FROM users UNION ALL SELECT name, id FROM admins';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithReorderedWhere(): void
    {
        $expected = 'SELECT id FROM users WHERE active = 1 AND role = "admin" UNION SELECT id FROM admins WHERE active = 1 AND role = "admin"';
        $actual = 'SELECT id FROM users WHERE role = "admin" AND active = 1 UNION SELECT id FROM admins WHERE role = "admin" AND active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testMultipleUnionWithReordering(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins UNION SELECT id, name FROM moderators';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins UNION SELECT name, id FROM moderators';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithOrderByAndLimit(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins ORDER BY id LIMIT 10';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins ORDER BY id LIMIT 10';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithReorderedQueries(): void
    {
        // Queries in different order should match after normalization
        $expected = 'SELECT id FROM users UNION SELECT id FROM admins UNION SELECT id FROM moderators';
        $actual = 'SELECT id FROM moderators UNION SELECT id FROM users UNION SELECT id FROM admins';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithComplexReordering(): void
    {
        $expected = 'SELECT id, name FROM users WHERE active = 1
                     UNION
                     SELECT id, name FROM admins WHERE role = "admin"';

        $actual = 'SELECT name, id FROM admins WHERE role = "admin"
                   UNION
                   SELECT name, id FROM users WHERE active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionPostgreSql(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins';

        $this->assertPostgreSqlEquals($expected, $actual);
    }

    public function testUnionShouldFailOnDifferentType(): void
    {
        $expected = 'SELECT id FROM users UNION SELECT id FROM admins';
        $actual = 'SELECT id FROM users UNION ALL SELECT id FROM admins';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionShouldFailOnDifferentQueryCount(): void
    {
        $expected = 'SELECT id FROM users UNION SELECT id FROM admins';
        $actual = 'SELECT id FROM users UNION SELECT id FROM admins UNION SELECT id FROM moderators';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    // Additional UNION test cases for comprehensive coverage

    public function testUnionAllWithQueryReordering(): void
    {
        // UNION ALL should also support query reordering
        $expected = 'SELECT id FROM users UNION ALL SELECT id FROM admins';
        $actual = 'SELECT id FROM admins UNION ALL SELECT id FROM users';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithManyQueries(): void
    {
        // Test with 4 queries in different orders
        $expected = 'SELECT id FROM users
                     UNION SELECT id FROM admins
                     UNION SELECT id FROM moderators
                     UNION SELECT id FROM guests';

        $actual = 'SELECT id FROM guests
                   UNION SELECT id FROM moderators
                   UNION SELECT id FROM users
                   UNION SELECT id FROM admins';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithDuplicateQueries(): void
    {
        // Same query twice should match
        $expected = 'SELECT id FROM users WHERE active = 1
                     UNION
                     SELECT id FROM users WHERE active = 1';

        $actual = 'SELECT id FROM users WHERE active = 1
                   UNION
                   SELECT id FROM users WHERE active = 1';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithOrderByOnly(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins ORDER BY id';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins ORDER BY id';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithLimitOnly(): void
    {
        $expected = 'SELECT id, name FROM users UNION SELECT id, name FROM admins LIMIT 5';
        $actual = 'SELECT name, id FROM users UNION SELECT name, id FROM admins LIMIT 5';

        $this->assertMySqlEquals($expected, $actual);
    }

    public function testNestedUnionInSubquery(): void
    {
        // Note: UNION inside a subquery is treated as a single expression value
        // and not recursively normalized. This is a known limitation of the current parser wrapper.
        // The subquery is stored as a string value in the AST, not as a nested structure.
        $this->markTestSkipped('Nested UNION normalization requires recursive subquery parsing - future enhancement');
    }

    public function testUnionWithCompletelyDifferentQueries(): void
    {
        // Completely different queries should fail
        $expected = 'SELECT id FROM users WHERE active = 1
                     UNION
                     SELECT id FROM admins WHERE active = 1';

        $actual = 'SELECT name FROM products WHERE price > 100
                   UNION
                   SELECT title FROM posts WHERE published = 1';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }

    public function testUnionWithDifferentWhereConditions(): void
    {
        // Same structure but different WHERE values should fail
        $expected = 'SELECT id FROM users WHERE active = 1
                     UNION
                     SELECT id FROM admins WHERE active = 1';

        $actual = 'SELECT id FROM users WHERE active = 0
                   UNION
                   SELECT id FROM admins WHERE active = 0';

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->assertMySqlEquals($expected, $actual);
    }
}
