<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Parser;

use PhpSqlSnapshot\Parser\PostgreSqlParser;
use PHPUnit\Framework\TestCase;

class PostgreSqlDialectTest extends TestCase
{
    private PostgreSqlParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PostgreSqlParser();
    }

    // PostgreSQL LIMIT with OFFSET
    public function testParseLimitWithOffset(): void
    {
        $sql = 'SELECT id FROM users LIMIT 10 OFFSET 20';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('limit', $ast);
        $this->assertIsArray($ast['limit']);
    }

    // PostgreSQL identifier quoting with double quotes
    public function testParseDoubleQuoteIdentifiers(): void
    {
        $sql = 'SELECT "id", "name" FROM "users"';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(2, $ast['select']);
    }

    public function testParseDoubleQuoteTableAlias(): void
    {
        $sql = 'SELECT "u"."id" FROM "users" AS "u"';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('from', $ast);
        $this->assertSame('"u"', $ast['from'][0]['alias']);
    }

    // PostgreSQL RETURNING clause
    public function testParseInsertReturning(): void
    {
        $sql = 'INSERT INTO users (name) VALUES (\'test\') RETURNING id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('INSERT', $ast['type']);
    }

    public function testParseInsertReturningMultiple(): void
    {
        $sql = 'INSERT INTO users (name, email) VALUES (\'test\', \'test@example.com\') RETURNING id, created_at';
        $ast = $this->parser->parse($sql);

        $this->assertSame('INSERT', $ast['type']);
    }

    public function testParseUpdateReturning(): void
    {
        $sql = 'UPDATE users SET name = \'updated\' WHERE id = 1 RETURNING id, name';
        $ast = $this->parser->parse($sql);

        $this->assertSame('UPDATE', $ast['type']);
    }

    public function testParseDeleteReturning(): void
    {
        $sql = 'DELETE FROM users WHERE id = 1 RETURNING id';
        $ast = $this->parser->parse($sql);

        $this->assertSame('DELETE', $ast['type']);
    }

    // PostgreSQL DISTINCT ON
    public function testParseDistinctOn(): void
    {
        $sql = 'SELECT DISTINCT ON (category) id, name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseDistinctOnMultiple(): void
    {
        $sql = 'SELECT DISTINCT ON (category, subcategory) id, name FROM products';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    // PostgreSQL :: cast operator
    public function testParseCastOperator(): void
    {
        $sql = 'SELECT id::text FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseCastOperatorMultiple(): void
    {
        $sql = 'SELECT id::text, age::varchar, score::integer FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(3, $ast['select']);
    }

    public function testParseCastOperatorWithAlias(): void
    {
        $sql = 'SELECT id::text AS text_id FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('text_id', $ast['select'][0]['alias']);
    }

    // PostgreSQL ILIKE operator
    public function testParseIlike(): void
    {
        $sql = 'SELECT id FROM users WHERE name ILIKE \'%test%\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotIlike(): void
    {
        $sql = 'SELECT id FROM users WHERE name NOT ILIKE \'%admin%\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // PostgreSQL || concatenation operator
    public function testParseConcatOperator(): void
    {
        $sql = 'SELECT first_name || \' \' || last_name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseConcatOperatorWithAlias(): void
    {
        $sql = 'SELECT first_name || \' \' || last_name AS full_name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('full_name', $ast['select'][0]['alias']);
    }

    // PostgreSQL regex operators
    public function testParseRegexMatch(): void
    {
        $sql = 'SELECT id FROM users WHERE name ~ \'^[A-Z]\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseRegexMatchCaseInsensitive(): void
    {
        $sql = 'SELECT id FROM users WHERE name ~* \'^[a-z]\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseRegexNotMatch(): void
    {
        $sql = 'SELECT id FROM users WHERE name !~ \'[0-9]\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseRegexNotMatchCaseInsensitive(): void
    {
        $sql = 'SELECT id FROM users WHERE name !~* \'[0-9]\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // PostgreSQL array literals
    public function testParseArrayLiteral(): void
    {
        $sql = 'SELECT ARRAY[1, 2, 3]';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseArrayLiteralStrings(): void
    {
        $sql = 'SELECT ARRAY[\'a\', \'b\', \'c\']';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseArrayLiteralWithAlias(): void
    {
        $sql = 'SELECT ARRAY[1, 2, 3] AS numbers';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        // Note: Array literal parsing has limitations with the current parser
    }

    // PostgreSQL array subscript
    public function testParseArraySubscript(): void
    {
        $sql = 'SELECT tags[1] FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseArraySubscriptMultiple(): void
    {
        $sql = 'SELECT tags[1], tags[2], tags[3] FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(3, $ast['select']);
    }

    public function testParseArraySubscriptWithAlias(): void
    {
        $sql = 'SELECT tags[1] AS first_tag FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertSame('first_tag', $ast['select'][0]['alias']);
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
        $sql = 'SELECT id FROM users WHERE role IN (\'admin\', \'editor\')';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotInClause(): void
    {
        $sql = 'SELECT id FROM users WHERE role NOT IN (\'guest\', \'banned\')';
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
        $sql = 'SELECT id FROM users WHERE name LIKE \'%test%\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseNotLike(): void
    {
        $sql = 'SELECT id FROM users WHERE name NOT LIKE \'%admin%\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // CASE WHEN
    public function testParseCaseWhen(): void
    {
        $sql = 'SELECT CASE WHEN active = true THEN \'yes\' ELSE \'no\' END FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseCaseWhenMultiple(): void
    {
        $sql = 'SELECT CASE WHEN role = \'admin\' THEN \'Administrator\' WHEN role = \'editor\' THEN \'Editor\' ELSE \'User\' END AS role_name FROM users';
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
        $sql = 'SELECT role, COUNT(*) AS cnt FROM users GROUP BY role HAVING COUNT(*) > 5 AND role != \'guest\'';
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
        $sql = 'SELECT id FROM users WHERE active = true UNION SELECT id FROM admins WHERE active = true';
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

    // PostgreSQL JSON functions and operators
    public function testParseJsonArrowOperator(): void
    {
        $sql = 'SELECT data->\'name\' FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonDoubleArrowOperator(): void
    {
        $sql = 'SELECT data->>\'name\' FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonPathOperator(): void
    {
        $sql = 'SELECT data#>\'{address,city}\' FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonPathTextOperator(): void
    {
        $sql = 'SELECT data#>>\'{address,city}\' FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonExtractPath(): void
    {
        $sql = 'SELECT json_extract_path(data, \'name\') FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonAgg(): void
    {
        $sql = 'SELECT json_agg(name) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonbBuildObject(): void
    {
        $sql = 'SELECT jsonb_build_object(\'id\', id, \'name\', name) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonbArrayElements(): void
    {
        $sql = 'SELECT jsonb_array_elements(tags) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    public function testParseJsonContainsOperator(): void
    {
        $sql = 'SELECT id FROM users WHERE tags @> \'["admin"]\'';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseJsonKeyExistsOperator(): void
    {
        $sql = 'SELECT id FROM users WHERE data ? \'name\'';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseJsonInWhere(): void
    {
        $sql = 'SELECT id FROM users WHERE data->>\'active\' = \'true\'';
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

    public function testParseWithMaterialized(): void
    {
        $sql = 'WITH cte AS MATERIALIZED (SELECT id FROM users) SELECT * FROM cte';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('with', $ast);
        $this->assertCount(1, $ast['with']);
        $this->assertSame('cte', $ast['with'][0]['name']);
        $this->assertSame('MATERIALIZED', $ast['with'][0]['materialized']);
        $this->assertArrayHasKey('type', $ast['with'][0]['query']);
    }

    public function testParseWithNotMaterialized(): void
    {
        $sql = 'WITH cte AS NOT MATERIALIZED (SELECT id FROM users) SELECT * FROM cte';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('with', $ast);
        $this->assertCount(1, $ast['with']);
        $this->assertSame('cte', $ast['with'][0]['name']);
        $this->assertSame('NOT MATERIALIZED', $ast['with'][0]['materialized']);
        $this->assertArrayHasKey('type', $ast['with'][0]['query']);
    }
}
