<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Parser;

use PhpSqlSnapshot\Exception\ParseException;

interface ParserInterface
{
    /**
     * Parse SQL query and return normalized AST structure.
     *
     * The returned array has the following structure:
     * [
     *     'type' => 'SELECT|INSERT|UPDATE|DELETE',
     *     'select' => [...],  // SELECT clause nodes
     *     'from' => [...],    // FROM clause nodes
     *     'where' => [...],   // WHERE clause nodes
     *     'orderBy' => [...], // ORDER BY clause nodes
     *     'groupBy' => [...], // GROUP BY clause nodes
     *     'limit' => [...],   // LIMIT clause nodes
     * ]
     *
     * Each node in the tree has:
     * [
     *     'type' => 'column|expression|operator|constant|function',
     *     'value' => 'actual value',
     *     'operator' => '=|AND|OR|>|<|etc',
     *     'children' => [...], // child nodes
     *     'alias' => 'optional alias',
     * ]
     *
     * @param string $sql SQL query to parse
     * @return array<string, mixed> Normalized AST structure
     * @throws ParseException If the SQL cannot be parsed
     */
    public function parse(string $sql): array;
}
