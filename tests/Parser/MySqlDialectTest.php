<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Parser;

use PhpSqlSnapshot\Parser\MySqlParser;
use PHPUnit\Framework\TestCase;

class MySqlDialectTest extends TestCase
{
    private MySqlParser $parser;

    protected function setUp(): void
    {
        $this->parser = new MySqlParser();
    }

    // MySQL LIMIT variations
    public function testParseLimitOffsetComma(): void
    {
        $sql = 'SELECT id FROM users LIMIT 10, 20';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('limit', $ast);
        $this->assertIsArray($ast['limit']);
    }

    public function testParseLimitWithOffset(): void
    {
        $sql = 'SELECT id FROM users LIMIT 10 OFFSET 20';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('limit', $ast);
        $this->assertIsArray($ast['limit']);
    }

    // MySQL identifier quoting with backticks
    public function testParseBacktickIdentifiers(): void
    {
        $sql = 'SELECT `id`, `name` FROM `users`';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(2, $ast['select']);
    }

    public function testParseBacktickTableAlias(): void
    {
        $sql = 'SELECT `u`.`id` FROM `users` AS `u`';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('from', $ast);
        $this->assertSame('`u`', $ast['from'][0]['alias']);
    }

    // MySQL IF function
    public function testParseIfFunction(): void
    {
        $sql = 'SELECT IF(active = 1, "yes", "no") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseIfFunctionWithAlias(): void
    {
        $sql = 'SELECT IF(active = 1, "active", "inactive") AS status FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('status', $ast['select'][0]['alias']);
    }

    // MySQL IFNULL function
    public function testParseIfnullFunction(): void
    {
        $sql = 'SELECT IFNULL(name, "unknown") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseIfnullWithColumn(): void
    {
        $sql = 'SELECT IFNULL(email, phone) AS contact FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('contact', $ast['select'][0]['alias']);
    }

    // MySQL GROUP_CONCAT
    public function testParseGroupConcat(): void
    {
        $sql = 'SELECT GROUP_CONCAT(name) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseGroupConcatWithSeparator(): void
    {
        $sql = 'SELECT GROUP_CONCAT(name SEPARATOR ", ") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseGroupConcatWithOrderBy(): void
    {
        $sql = 'SELECT GROUP_CONCAT(name ORDER BY name ASC) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    // MySQL DATE_FORMAT
    public function testParseDateFormat(): void
    {
        $sql = 'SELECT DATE_FORMAT(created_at, "%Y-%m-%d") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseDateFormatWithAlias(): void
    {
        $sql = 'SELECT DATE_FORMAT(created_at, "%Y-%m-%d") AS formatted_date FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('formatted_date', $ast['select'][0]['alias']);
    }

    // MySQL CONCAT_WS
    public function testParseConcatWs(): void
    {
        $sql = 'SELECT CONCAT_WS("-", first_name, last_name) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseConcatWsWithAlias(): void
    {
        $sql = 'SELECT CONCAT_WS(" ", first_name, middle_name, last_name) AS full_name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('full_name', $ast['select'][0]['alias']);
    }

    // MySQL ON DUPLICATE KEY UPDATE
    public function testParseInsertOnDuplicateKeyUpdate(): void
    {
        $sql = 'INSERT INTO users (id, name) VALUES (1, "test") ON DUPLICATE KEY UPDATE name = "test"';
        $ast = $this->parser->parse($sql);

        $this->assertSame('INSERT', $ast['type']);
    }

    public function testParseInsertOnDuplicateKeyUpdateMultiple(): void
    {
        $sql = 'INSERT INTO users (id, name, email) VALUES (1, "test", "test@example.com") ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email)';
        $ast = $this->parser->parse($sql);

        $this->assertSame('INSERT', $ast['type']);
    }

    // Boolean literals
    public function testParseBooleanTrue(): void
    {
        $sql = 'SELECT id FROM users WHERE active = true';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseBooleanFalse(): void
    {
        $sql = 'SELECT id FROM users WHERE active = false';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // NULL comparison
    public function testParseIsNull(): void
    {
        $sql = 'SELECT id FROM users WHERE deleted_at IS NULL';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseIsNotNull(): void
    {
        $sql = 'SELECT id FROM users WHERE deleted_at IS NOT NULL';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // IN clause
    public function testParseInClause(): void
    {
        $sql = 'SELECT id FROM users WHERE role IN ("admin", "editor")';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotInClause(): void
    {
        $sql = 'SELECT id FROM users WHERE role NOT IN ("guest", "banned")';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // BETWEEN
    public function testParseBetween(): void
    {
        $sql = 'SELECT id FROM users WHERE age BETWEEN 18 AND 65';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotBetween(): void
    {
        $sql = 'SELECT id FROM users WHERE age NOT BETWEEN 0 AND 17';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // LIKE
    public function testParseLike(): void
    {
        $sql = 'SELECT id FROM users WHERE name LIKE "%test%"';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotLike(): void
    {
        $sql = 'SELECT id FROM users WHERE name NOT LIKE "%admin%"';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // CASE WHEN
    public function testParseCaseWhen(): void
    {
        $sql = 'SELECT CASE WHEN active = 1 THEN "yes" ELSE "no" END FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseCaseWhenMultiple(): void
    {
        $sql = 'SELECT CASE WHEN role = "admin" THEN "Administrator" WHEN role = "editor" THEN "Editor" ELSE "User" END AS role_name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('alias', $ast['select'][0]);
    }

    // Subqueries
    public function testParseSubqueryInFrom(): void
    {
        $sql = 'SELECT * FROM (SELECT id FROM users) AS subquery';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseSubqueryInWhere(): void
    {
        $sql = 'SELECT id FROM users WHERE id IN (SELECT user_id FROM orders)';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // JOINs
    public function testParseInnerJoin(): void
    {
        $sql = 'SELECT u.id FROM users u JOIN orders o ON u.id = o.user_id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseLeftJoin(): void
    {
        $sql = 'SELECT u.id FROM users u LEFT JOIN orders o ON u.id = o.user_id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseRightJoin(): void
    {
        $sql = 'SELECT u.id FROM users u RIGHT JOIN orders o ON u.id = o.user_id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseMultipleJoins(): void
    {
        $sql = 'SELECT u.id FROM users u JOIN orders o ON u.id = o.user_id JOIN products p ON o.product_id = p.id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    // Aggregate functions
    public function testParseCount(): void
    {
        $sql = 'SELECT COUNT(*) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseMultipleAggregates(): void
    {
        $sql = 'SELECT COUNT(*), MAX(age), MIN(age), AVG(score), SUM(points) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(5, $ast['select']);
    }

    // HAVING
    public function testParseHaving(): void
    {
        $sql = 'SELECT role, COUNT(*) FROM users GROUP BY role HAVING COUNT(*) > 5';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('groupBy', $ast);
    }

    public function testParseHavingWithMultipleConditions(): void
    {
        $sql = 'SELECT role, COUNT(*) AS cnt FROM users GROUP BY role HAVING COUNT(*) > 5 AND role != "guest"';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    // UNION queries
    public function testParseSimpleUnion(): void
    {
        $sql = 'SELECT id FROM users UNION SELECT id FROM admins';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertArrayHasKey('queries', $ast);
        $this->assertCount(2, $ast['queries']);
        $this->assertSame('SELECT', $ast['queries'][0]['type']);
        $this->assertSame('SELECT', $ast['queries'][1]['type']);
    }

    public function testParseUnionAll(): void
    {
        $sql = 'SELECT id FROM users UNION ALL SELECT id FROM admins';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION ALL', $ast['type']);
        $this->assertArrayHasKey('queries', $ast);
        $this->assertCount(2, $ast['queries']);
    }

    public function testParseMultipleUnion(): void
    {
        $sql = 'SELECT id FROM users UNION SELECT id FROM admins UNION SELECT id FROM moderators';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertCount(3, $ast['queries']);
    }

    public function testParseUnionWithWhere(): void
    {
        $sql = 'SELECT id FROM users WHERE active = 1 UNION SELECT id FROM admins WHERE active = 1';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertArrayHasKey('where', $ast['queries'][0]);
        $this->assertArrayHasKey('where', $ast['queries'][1]);
    }

    public function testParseUnionWithOrderBy(): void
    {
        $sql = 'SELECT id FROM users UNION SELECT id FROM admins ORDER BY id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertArrayHasKey('orderBy', $ast);
        $this->assertCount(1, $ast['orderBy']);
        $this->assertSame('ASC', $ast['orderBy'][0]['direction']);
    }

    public function testParseUnionWithLimit(): void
    {
        $sql = 'SELECT id FROM users UNION SELECT id FROM admins LIMIT 10';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertArrayHasKey('limit', $ast);
        $this->assertSame('10', $ast['limit'][0]['value']);
    }

    public function testParseUnionWithOrderByAndLimit(): void
    {
        $sql = 'SELECT id FROM users UNION SELECT id FROM admins ORDER BY id LIMIT 10';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertArrayHasKey('orderBy', $ast);
        $this->assertArrayHasKey('limit', $ast);
    }

    public function testParseUnionWithDifferentColumns(): void
    {
        $sql = 'SELECT id, name FROM users UNION SELECT id, email FROM admins';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
        $this->assertCount(2, $ast['queries'][0]['select']);
        $this->assertCount(2, $ast['queries'][1]['select']);
    }

    // JSON functions
    public function testParseJsonExtract(): void
    {
        $sql = 'SELECT JSON_EXTRACT(data, "$.name") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonObject(): void
    {
        $sql = 'SELECT JSON_OBJECT("id", id, "name", name) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonArray(): void
    {
        $sql = 'SELECT JSON_ARRAY(id, name, email) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonContains(): void
    {
        $sql = 'SELECT id FROM users WHERE JSON_CONTAINS(tags, \'["admin"]\', \'$\')';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseJsonArrowOperator(): void
    {
        $sql = 'SELECT data->"$.name" FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonDoubleArrowOperator(): void
    {
        $sql = 'SELECT data->>"$.name" FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonSet(): void
    {
        $sql = 'SELECT JSON_SET(data, "$.name", "John") FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonInWhere(): void
    {
        $sql = 'SELECT id FROM users WHERE JSON_EXTRACT(data, "$.active") = true';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('where', $ast);
    }

    // WITH clause (Common Table Expression)
    public function testParseSimpleWith(): void
    {
        $sql = 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('with', $ast);
    }

    public function testParseWithMultipleCtes(): void
    {
        $sql = 'WITH cte1 AS (SELECT id FROM users), cte2 AS (SELECT id FROM admins) SELECT * FROM cte1 UNION SELECT * FROM cte2';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UNION', $ast['type']);
    }

    public function testParseRecursiveWith(): void
    {
        $sql = 'WITH RECURSIVE cte AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM cte WHERE n < 5) SELECT * FROM cte';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('with', $ast);
    }

    public function testParseWithInSubquery(): void
    {
        $sql = 'WITH cte AS (SELECT id, name FROM users WHERE active = 1) SELECT * FROM cte WHERE id > 10';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('with', $ast);
        $this->assertArrayHasKey('where', $ast);
    }
}
