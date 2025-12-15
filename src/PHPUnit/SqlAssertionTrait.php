<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\PHPUnit;

use PhpSqlSnapshot\Comparator\AstComparator;
use PhpSqlSnapshot\Exception\ParseException;
use PhpSqlSnapshot\Normalizer\AstNormalizer;
use PhpSqlSnapshot\Parser\MySqlParser;
use PhpSqlSnapshot\Parser\ParserInterface;
use PhpSqlSnapshot\Parser\PostgreSqlParser;
use PHPUnit\Framework\Assert;

trait SqlAssertionTrait
{
    private static ?AstNormalizer $astNormalizer = null;

    private static ?AstComparator $astComparator = null;

    private static ?MySqlParser $mySqlParser = null;

    private static ?PostgreSqlParser $postgreSqlParser = null;

    /**
     * Assert that two SQL queries are semantically equal using AST comparison.
     *
     * @param string $expected Expected SQL query
     * @param string $actual Actual SQL query
     * @param string $databaseType Database type ('mysql' or 'postgresql')
     * @param string $message Optional failure message
     */
    protected function assertSqlEquals(
        string $expected,
        string $actual,
        string $databaseType = 'mysql',
        string $message = '',
    ): void {
        $parser = $this->getParser($databaseType);
        $this->performSqlAssertion($expected, $actual, $parser, $message);
    }

    /**
     * Assert that two MySQL queries are semantically equal using AST comparison.
     *
     * @param string $expected Expected SQL query
     * @param string $actual Actual SQL query
     * @param string $message Optional failure message
     */
    protected function assertMySqlEquals(
        string $expected,
        string $actual,
        string $message = '',
    ): void {
        $this->performSqlAssertion($expected, $actual, $this->getMySqlParser(), $message);
    }

    /**
     * Assert that two PostgreSQL queries are semantically equal using AST comparison.
     *
     * @param string $expected Expected SQL query
     * @param string $actual Actual SQL query
     * @param string $message Optional failure message
     */
    protected function assertPostgreSqlEquals(
        string $expected,
        string $actual,
        string $message = '',
    ): void {
        $this->performSqlAssertion($expected, $actual, $this->getPostgreSqlParser(), $message);
    }

    /**
     * Perform the actual SQL assertion.
     */
    private function performSqlAssertion(
        string $expected,
        string $actual,
        ParserInterface $parser,
        string $message,
    ): void {
        try {
            // Parse both queries
            $expectedAst = $parser->parse($expected);
            $actualAst = $parser->parse($actual);

            // Normalize ASTs
            $normalizer = $this->getAstNormalizer();
            $normalizedExpected = $normalizer->normalize($expectedAst);
            $normalizedActual = $normalizer->normalize($actualAst);

            // Compare ASTs
            $comparator = $this->getAstComparator();
            $isEqual = $comparator->compare($normalizedExpected, $normalizedActual);

            if (!$isEqual) {
                $errorMessage = $this->buildErrorMessage($message, $expected, $actual, $comparator);
                Assert::fail($errorMessage);
            }

            // If we reach here, the assertion passed
            Assert::assertTrue(true);
        } catch (ParseException $e) {
            Assert::fail(
                ($message ? "$message\n" : '') .
                "Failed to parse SQL query: {$e->getMessage()}",
            );
        }
    }

    /**
     * Build detailed error message for assertion failure.
     */
    private function buildErrorMessage(
        string $userMessage,
        string $expected,
        string $actual,
        AstComparator $comparator,
    ): string {
        $message = '';

        if ($userMessage) {
            $message .= "$userMessage\n\n";
        }

        $message .= "Failed asserting that two SQL queries are semantically equal.\n\n";
        $message .= "Expected SQL:\n";
        $message .= '  ' . $this->formatSql($expected) . "\n\n";
        $message .= "Actual SQL:\n";
        $message .= '  ' . $this->formatSql($actual) . "\n\n";
        $message .= "Differences:\n";

        $differences = $comparator->getDifferences();
        foreach ($differences as $i => $diff) {
            $message .= sprintf("  %d. %s\n", $i + 1, $diff);
        }

        return $message;
    }

    /**
     * Format SQL for display in error messages.
     */
    private function formatSql(string $sql): string
    {
        $sql = trim($sql);

        // If SQL is too long, truncate it
        if (strlen($sql) > 200) {
            return substr($sql, 0, 197) . '...';
        }

        return $sql;
    }

    /**
     * Get parser for the specified database type.
     */
    private function getParser(string $databaseType): ParserInterface
    {
        return match (strtolower($databaseType)) {
            'mysql' => $this->getMySqlParser(),
            'postgresql', 'postgres', 'pgsql' => $this->getPostgreSqlParser(),
            default => throw new \InvalidArgumentException(
                "Unsupported database type: $databaseType. Supported types: mysql, postgresql",
            ),
        };
    }

    /**
     * Get MySQL parser instance.
     */
    private function getMySqlParser(): MySqlParser
    {
        if (self::$mySqlParser === null) {
            self::$mySqlParser = new MySqlParser();
        }

        return self::$mySqlParser;
    }

    /**
     * Get PostgreSQL parser instance.
     */
    private function getPostgreSqlParser(): PostgreSqlParser
    {
        if (self::$postgreSqlParser === null) {
            self::$postgreSqlParser = new PostgreSqlParser();
        }

        return self::$postgreSqlParser;
    }

    /**
     * Get AST normalizer instance.
     */
    private function getAstNormalizer(): AstNormalizer
    {
        if (self::$astNormalizer === null) {
            self::$astNormalizer = new AstNormalizer();
        }

        return self::$astNormalizer;
    }

    /**
     * Get AST comparator instance.
     */
    private function getAstComparator(): AstComparator
    {
        if (self::$astComparator === null) {
            self::$astComparator = new AstComparator();
        }

        return self::$astComparator;
    }
}
