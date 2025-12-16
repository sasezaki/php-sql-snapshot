<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Parser;

use PhpSqlSnapshot\Exception\ParseException;

class PostgreSqlParser implements ParserInterface
{
    public function __construct()
    {
        if (!extension_loaded('pg_query')) {
            throw new ParseException(
                'PostgreSQL parser requires the pg_query extension. ' .
                'Please install it: https://github.com/flow-php/pg-query-ext',
            );
        }

        if (!function_exists('pg_query_parse')) {
            throw new ParseException(
                'pg_query_parse function not found. Please ensure the pg_query extension is properly installed.',
            );
        }
    }

    public function parse(string $sql): array
    {
        if (empty(trim($sql))) {
            throw new ParseException('SQL query cannot be empty');
        }

        try {
            // pg_query_parse returns JSON string
            $jsonResult = pg_query_parse($sql);

            if ($jsonResult === false) {
                throw new ParseException("Failed to parse PostgreSQL query: {$sql}");
            }

            $parsed = json_decode($jsonResult, true);

            if (!is_array($parsed) || !isset($parsed['stmts']) || !is_array($parsed['stmts']) || empty($parsed['stmts'])) {
                throw new ParseException("Invalid parse result for PostgreSQL query: {$sql}");
            }

            // Get the first statement
            $firstStmt = $parsed['stmts'][0] ?? null;
            if (!is_array($firstStmt) || !isset($firstStmt['stmt']) || !is_array($firstStmt['stmt'])) {
                throw new ParseException("No statement found in PostgreSQL query: {$sql}");
            }

            return $this->convertToUnifiedAst($firstStmt['stmt']);
        } catch (ParseException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ParseException("Failed to parse PostgreSQL query: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Convert pg_query AST to unified AST format.
     *
     * @param array<string, mixed> $parsed
     * @return array<string, mixed>
     */
    private function convertToUnifiedAst(array $parsed): array
    {
        $result = [];

        // pg_query_parse returns format like: {"SelectStmt": {...}}
        // Extract the statement type and data
        $stmtType = array_key_first($parsed);
        if ($stmtType === null) {
            return $result;
        }

        $stmtData = $parsed[$stmtType] ?? null;
        if (!is_array($stmtData)) {
            return $result;
        }

        if ($stmtType === 'SelectStmt') {
            $result['type'] = 'SELECT';
            $result = array_merge($result, $this->convertSelectStmt($stmtData));
        } elseif ($stmtType === 'InsertStmt') {
            $result['type'] = 'INSERT';
        } elseif ($stmtType === 'UpdateStmt') {
            $result['type'] = 'UPDATE';
        } elseif ($stmtType === 'DeleteStmt') {
            $result['type'] = 'DELETE';
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $stmt
     * @return array<string, mixed>
     */
    private function convertSelectStmt(array $stmt): array
    {
        $result = [];

        // Convert target list (SELECT clause)
        if (isset($stmt['targetList']) && is_array($stmt['targetList'])) {
            $result['select'] = $this->convertTargetList($stmt['targetList']);
        }

        // Convert FROM clause
        if (isset($stmt['fromClause']) && is_array($stmt['fromClause'])) {
            $result['from'] = $this->convertFromClause($stmt['fromClause']);
        }

        // Convert WHERE clause
        if (isset($stmt['whereClause']) && is_array($stmt['whereClause'])) {
            $result['where'] = $this->convertWhereClause($stmt['whereClause']);
        }

        // Convert ORDER BY clause
        if (isset($stmt['sortClause']) && is_array($stmt['sortClause'])) {
            $result['orderBy'] = $this->convertSortClause($stmt['sortClause']);
        }

        // Convert GROUP BY clause
        if (isset($stmt['groupClause']) && is_array($stmt['groupClause'])) {
            $result['groupBy'] = $this->convertGroupClause($stmt['groupClause']);
        }

        // Convert LIMIT clause
        if (isset($stmt['limitCount']) && is_array($stmt['limitCount'])) {
            $result['limit'] = $this->convertLimitClause($stmt['limitCount']);
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $targetList
     * @return array<int, array<string, mixed>>
     */
    private function convertTargetList(array $targetList): array
    {
        $result = [];

        foreach ($targetList as $target) {
            $node = [
                'type' => 'column',
                'value' => $this->extractValue($target),
            ];

            if (isset($target['name'])) {
                $node['alias'] = $target['name'];
            }

            if (isset($target['val']) && is_array($target['val'])) {
                $node['children'] = [$this->convertExpression($target['val'])];
            }

            $result[] = $node;
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $fromClause
     * @return array<int, array<string, mixed>>
     */
    private function convertFromClause(array $fromClause): array
    {
        $result = [];

        foreach ($fromClause as $from) {
            $node = [
                'type' => 'table',
                'value' => $this->extractTableName($from),
            ];

            if (isset($from['alias']['aliasname'])) {
                $node['alias'] = $from['alias']['aliasname'];
            }

            $result[] = $node;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $whereClause
     * @return array<int, array<string, mixed>>
     */
    private function convertWhereClause(array $whereClause): array
    {
        return [$this->convertExpression($whereClause)];
    }

    /**
     * @param array<int, array<string, mixed>> $sortClause
     * @return array<int, array<string, mixed>>
     */
    private function convertSortClause(array $sortClause): array
    {
        $result = [];

        foreach ($sortClause as $sort) {
            $direction = 'ASC';
            if (isset($sort['sortby_dir']) && is_int($sort['sortby_dir'])) {
                $direction = $this->convertSortDirection($sort['sortby_dir']);
            }

            $node = [
                'type' => 'order',
                'value' => $this->extractValue($sort),
                'direction' => $direction,
            ];

            $result[] = $node;
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $groupClause
     * @return array<int, array<string, mixed>>
     */
    private function convertGroupClause(array $groupClause): array
    {
        $result = [];

        foreach ($groupClause as $group) {
            $node = [
                'type' => 'group',
                'value' => $this->extractValue($group),
            ];

            $result[] = $node;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $limitClause
     * @return array<int, array<string, mixed>>
     */
    private function convertLimitClause(array $limitClause): array
    {
        return [
            [
                'type' => 'limit',
                'value' => $this->extractValue($limitClause),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $expr
     * @return array<string, mixed>
     */
    private function convertExpression(array $expr): array
    {
        $nodeType = $expr['_nodeType'] ?? '';

        if (is_string($nodeType)) {
            $mappedType = $this->mapNodeTypeToUnified($nodeType);
        } else {
            $mappedType = 'expression';
        }

        $node = [
            'type' => $mappedType,
            'value' => $this->extractValue($expr),
        ];

        // Handle operators
        if ($nodeType === 'A_Expr' && isset($expr['name']) && is_array($expr['name'])) {
            $node['type'] = 'operator';
            $node['operator'] = $this->extractOperator($expr['name']);

            $children = [];
            if (isset($expr['lexpr']) && is_array($expr['lexpr'])) {
                $children[] = $this->convertExpression($expr['lexpr']);
            }
            if (isset($expr['rexpr']) && is_array($expr['rexpr'])) {
                $children[] = $this->convertExpression($expr['rexpr']);
            }

            if (!empty($children)) {
                $node['children'] = $children;
            }
        }

        // Handle boolean expressions (AND, OR)
        if ($nodeType === 'BoolExpr' && isset($expr['args']) && is_array($expr['args'])) {
            $node['type'] = 'operator';
            $node['operator'] = $this->extractBoolOperator($expr);
            $node['children'] = array_map(
                fn ($arg) => is_array($arg) ? $this->convertExpression($arg) : [],
                $expr['args'],
            );
        }

        return $node;
    }

    private function mapNodeTypeToUnified(string $nodeType): string
    {
        return match ($nodeType) {
            'ColumnRef' => 'column',
            'A_Const' => 'constant',
            'A_Expr', 'BoolExpr' => 'operator',
            'FuncCall' => 'function',
            default => 'expression',
        };
    }

    /**
     * @param array<string, mixed> $node
     */
    private function extractValue(array $node): string
    {
        $nodeType = $node['_nodeType'] ?? '';

        if ($nodeType === 'ColumnRef' && isset($node['fields']) && is_array($node['fields'])) {
            return $this->extractColumnName($node['fields']);
        }

        if ($nodeType === 'A_Const' && isset($node['val']) && is_array($node['val'])) {
            return $this->extractConstantValue($node['val']);
        }

        if (isset($node['val']) && is_array($node['val'])) {
            return $this->extractValue($node['val']);
        }

        return '';
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     */
    private function extractColumnName(array $fields): string
    {
        $parts = [];
        foreach ($fields as $field) {
            if (isset($field['str'])) {
                $parts[] = $field['str'];
            }
        }

        return implode('.', $parts);
    }

    /**
     * @param array<string, mixed> $val
     */
    private function extractConstantValue(array $val): string
    {
        if (isset($val['ival'])) {
            if (is_int($val['ival']) || is_float($val['ival'])) {
                return (string) $val['ival'];
            }
        }
        if (isset($val['str']) && is_string($val['str'])) {
            return $val['str'];
        }

        return '';
    }

    /**
     * @param array<string, mixed> $from
     */
    private function extractTableName(array $from): string
    {
        if (isset($from['relname']) && is_string($from['relname'])) {
            return $from['relname'];
        }

        return '';
    }

    /**
     * @param array<int, array<string, mixed>> $name
     */
    private function extractOperator(array $name): string
    {
        if (isset($name[0]['str']) && is_string($name[0]['str'])) {
            return $name[0]['str'];
        }

        return '';
    }

    // PostgreSQL bool operator constants (from libpg_query)
    private const BOOLOP_AND = 0;

    private const BOOLOP_OR = 1;

    private const BOOLOP_NOT = 2;

    // PostgreSQL sort direction constants (from libpg_query)
    private const SORTBY_ASC = 0;

    private const SORTBY_DESC = 1;

    /**
     * @param array<string, mixed> $expr
     */
    private function extractBoolOperator(array $expr): string
    {
        if (isset($expr['boolop'])) {
            return match ($expr['boolop']) {
                self::BOOLOP_AND => 'AND',
                self::BOOLOP_OR => 'OR',
                self::BOOLOP_NOT => 'NOT',
                default => 'UNKNOWN',
            };
        }

        return 'UNKNOWN';
    }

    private function convertSortDirection(int $direction): string
    {
        return match ($direction) {
            self::SORTBY_ASC => 'ASC',
            self::SORTBY_DESC => 'DESC',
            default => 'ASC',
        };
    }
}
