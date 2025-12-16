<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Parser;

use PhpSqlSnapshot\Exception\ParseException;
use PhpSqlSnapshot\Parser\PostgreSqlParser;
use PHPUnit\Framework\TestCase;

class PostgreSqlParserTest extends TestCase
{
    private ?PostgreSqlParser $parser = null;

    private bool $extensionLoaded = false;

    protected function setUp(): void
    {
        $this->extensionLoaded = extension_loaded('pg_query');

        if (!$this->extensionLoaded) {
            $this->markTestSkipped('pg_query extension is not installed');
        }

        $this->parser = new PostgreSqlParser();
    }

    // Basic SELECT tests
    public function testParseSimpleSelect(): void
    {
        $sql = 'SELECT id FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
        $this->assertCount(1, $ast['select']);
        $this->assertSame('column', $ast['select'][0]['type']);
    }

    public function testParseSelectMultipleColumns(): void
    {
        $sql = 'SELECT id, name, email FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertCount(3, $ast['select']);
    }

    public function testParseSelectWithAlias(): void
    {
        $sql = 'SELECT id AS user_id, name AS user_name FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['select'][0]);
        $this->assertArrayHasKey('alias', $ast['select'][1]);
    }

    public function testParseSelectStar(): void
    {
        $sql = 'SELECT * FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertIsArray($ast['select']);
    }

    // FROM clause tests
    public function testParseFromSingleTable(): void
    {
        $sql = 'SELECT id FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('from', $ast);
        $this->assertCount(1, $ast['from']);
        $this->assertSame('table', $ast['from'][0]['type']);
        $this->assertSame('users', $ast['from'][0]['value']);
    }

    public function testParseFromWithTableAlias(): void
    {
        $sql = 'SELECT u.id FROM users AS u';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('alias', $ast['from'][0]);
        $this->assertSame('u', $ast['from'][0]['alias']);
    }

    // WHERE clause tests
    public function testParseWhereSimpleCondition(): void
    {
        $sql = 'SELECT id FROM users WHERE active = 1';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
        $this->assertCount(1, $ast['where']);
        $this->assertSame('operator', $ast['where'][0]['type']);
        $this->assertSame('=', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithAnd(): void
    {
        $sql = 'SELECT id FROM users WHERE active = 1 AND role = \'admin\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
        $this->assertSame('operator', $ast['where'][0]['type']);
        $this->assertSame('AND', $ast['where'][0]['operator']);
        $this->assertCount(2, $ast['where'][0]['children']);
    }

    public function testParseWhereWithOr(): void
    {
        $sql = 'SELECT id FROM users WHERE role = \'admin\' OR role = \'editor\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
        $this->assertSame('OR', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithMultipleAnd(): void
    {
        $sql = 'SELECT id FROM users WHERE active = 1 AND role = \'admin\' AND age > 18';
        $ast = $this->parser->parse($sql);

        $this->assertSame('AND', $ast['where'][0]['operator']);
        $this->assertCount(3, $ast['where'][0]['children']);
    }

    public function testParseWhereWithGreaterThan(): void
    {
        $sql = 'SELECT id FROM users WHERE age > 18';
        $ast = $this->parser->parse($sql);

        $this->assertSame('>', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithLessThan(): void
    {
        $sql = 'SELECT id FROM users WHERE age < 65';
        $ast = $this->parser->parse($sql);

        $this->assertSame('<', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithGreaterThanOrEqual(): void
    {
        $sql = 'SELECT id FROM users WHERE age >= 18';
        $ast = $this->parser->parse($sql);

        $this->assertSame('>=', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithLessThanOrEqual(): void
    {
        $sql = 'SELECT id FROM users WHERE age <= 65';
        $ast = $this->parser->parse($sql);

        $this->assertSame('<=', $ast['where'][0]['operator']);
    }

    public function testParseWhereWithNotEqual(): void
    {
        $sql = 'SELECT id FROM users WHERE status != \'deleted\'';
        $ast = $this->parser->parse($sql);

        $this->assertSame('!=', $ast['where'][0]['operator']);
    }

    // ORDER BY tests
    public function testParseOrderBySingleColumn(): void
    {
        $sql = 'SELECT id FROM users ORDER BY name';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('orderBy', $ast);
        $this->assertCount(1, $ast['orderBy']);
        $this->assertSame('order', $ast['orderBy'][0]['type']);
    }

    public function testParseOrderByWithAsc(): void
    {
        $sql = 'SELECT id FROM users ORDER BY name ASC';
        $ast = $this->parser->parse($sql);

        $this->assertSame('ASC', $ast['orderBy'][0]['direction']);
    }

    public function testParseOrderByWithDesc(): void
    {
        $sql = 'SELECT id FROM users ORDER BY name DESC';
        $ast = $this->parser->parse($sql);

        $this->assertSame('DESC', $ast['orderBy'][0]['direction']);
    }

    public function testParseOrderByMultipleColumns(): void
    {
        $sql = 'SELECT id FROM users ORDER BY name ASC, age DESC';
        $ast = $this->parser->parse($sql);

        $this->assertCount(2, $ast['orderBy']);
        $this->assertSame('ASC', $ast['orderBy'][0]['direction']);
        $this->assertSame('DESC', $ast['orderBy'][1]['direction']);
    }

    // GROUP BY tests
    public function testParseGroupBySingleColumn(): void
    {
        $sql = 'SELECT role, COUNT(*) FROM users GROUP BY role';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('groupBy', $ast);
        $this->assertCount(1, $ast['groupBy']);
        $this->assertSame('group', $ast['groupBy'][0]['type']);
    }

    public function testParseGroupByMultipleColumns(): void
    {
        $sql = 'SELECT role, department, COUNT(*) FROM users GROUP BY role, department';
        $ast = $this->parser->parse($sql);

        $this->assertCount(2, $ast['groupBy']);
    }

    // LIMIT tests
    public function testParseLimitSingle(): void
    {
        $sql = 'SELECT id FROM users LIMIT 10';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('limit', $ast);
        $this->assertIsArray($ast['limit']);
        $this->assertSame('limit', $ast['limit'][0]['type']);
    }

    public function testParseLimitWithOffset(): void
    {
        $sql = 'SELECT id FROM users LIMIT 10 OFFSET 20';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('limit', $ast);
        $this->assertIsArray($ast['limit']);
    }

    // Complex queries
    public function testParseComplexQueryWithAllClauses(): void
    {
        $sql = 'SELECT id, name FROM users WHERE active = 1 AND role = \'admin\' GROUP BY role ORDER BY name ASC LIMIT 10';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('select', $ast);
        $this->assertArrayHasKey('from', $ast);
        $this->assertArrayHasKey('where', $ast);
        $this->assertArrayHasKey('groupBy', $ast);
        $this->assertArrayHasKey('orderBy', $ast);
        $this->assertArrayHasKey('limit', $ast);
    }

    // Edge cases
    public function testParseWithExtraWhitespace(): void
    {
        $sql = 'SELECT   id   FROM   users   WHERE   active = 1';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
        $this->assertArrayHasKey('from', $ast);
    }

    public function testParseWithNewlines(): void
    {
        $sql = "SELECT id\nFROM users\nWHERE active = 1";
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseWithTabs(): void
    {
        $sql = "SELECT\tid\tFROM\tusers";
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseWithDoubleQuotes(): void
    {
        $sql = 'SELECT "id" FROM "users" WHERE "active" = 1';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseWithSingleQuotes(): void
    {
        $sql = "SELECT id FROM users WHERE name = 'John Doe'";
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // Error cases
    public function testParseEmptyStringShouldThrowException(): void
    {
        $this->expectException(ParseException::class);
        $this->parser->parse('');
    }

    public function testParseInvalidSqlShouldThrowException(): void
    {
        $this->expectException(ParseException::class);
        $this->parser->parse('INVALID SQL QUERY');
    }

    // Numeric values
    public function testParseWithIntegerValue(): void
    {
        $sql = 'SELECT id FROM users WHERE age = 25';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseWithFloatValue(): void
    {
        $sql = 'SELECT id FROM users WHERE score = 98.5';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseWithNegativeNumber(): void
    {
        $sql = 'SELECT id FROM users WHERE balance = -100';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // Boolean values (PostgreSQL specific)
    public function testParseWithBooleanTrue(): void
    {
        $sql = 'SELECT id FROM users WHERE active = true';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseWithBooleanFalse(): void
    {
        $sql = 'SELECT id FROM users WHERE active = false';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // Functions
    public function testParseWithFunction(): void
    {
        $sql = 'SELECT COUNT(*) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertIsArray($ast['select']);
    }

    public function testParseWithMultipleFunctions(): void
    {
        $sql = 'SELECT COUNT(*), MAX(age), MIN(age) FROM users';
        $ast = $this->parser->parse($sql);

        $this->assertCount(3, $ast['select']);
    }

    // Case sensitivity
    public function testParseLowercaseKeywords(): void
    {
        $sql = 'select id from users where active = 1';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    public function testParseMixedCaseKeywords(): void
    {
        $sql = 'SeLeCt id FrOm users WhErE active = 1';
        $ast = $this->parser->parse($sql);

        $this->assertSame('SELECT', $ast['type']);
    }

    // NULL checks
    public function testParseWhereIsNull(): void
    {
        $sql = 'SELECT id FROM users WHERE deleted_at IS NULL';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    public function testParseWhereIsNotNull(): void
    {
        $sql = 'SELECT id FROM users WHERE deleted_at IS NOT NULL';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // Array operations (PostgreSQL specific)
    public function testParseWithAnyArray(): void
    {
        $sql = 'SELECT id FROM users WHERE role = ANY(ARRAY[\'admin\', \'editor\'])';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // CAST (PostgreSQL specific)
    public function testParseWithCast(): void
    {
        $sql = 'SELECT id FROM users WHERE age::text = \'25\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // ILIKE (PostgreSQL specific)
    public function testParseWhereWithILike(): void
    {
        $sql = 'SELECT id FROM users WHERE name ILIKE \'john%\'';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('where', $ast);
    }

    // Schema-qualified table names
    public function testParseWithSchema(): void
    {
        $sql = 'SELECT id FROM public.users';
        $ast = $this->parser->parse($sql);

        $this->assertArrayHasKey('from', $ast);
    }

    public function testConstructorThrowsExceptionWhenExtensionNotLoaded(): void
    {
        if ($this->extensionLoaded) {
            $this->markTestSkipped('pg_query extension is loaded');
        }

        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('pg_query extension');
        new PostgreSqlParser();
    }
}
