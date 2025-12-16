<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Parser;

use Flow\PgQuery\Parser;
use PhpSqlSnapshot\Exception\ParseException;

class PostgreSqlParser implements ParserInterface
{
    private Parser $parser;

    public function __construct()
    {
        if (!extension_loaded('pg_query')) {
            throw new ParseException(
                'PostgreSQL parser requires the pg_query extension. ' .
                'Please install it: https://github.com/pganalyze/pg_query_php',
            );
        }

        $this->parser = new Parser();
    }

    public function parse(string $sql): array
    {
        try {
            $result = $this->parser->parse($sql);

            $ast = [];
            foreach ($result->getStmts() as $stmt) {
                $node = $stmt->getStmt();
                $ast[] = $this->convertNodeToArray($node);
            }

            if (empty($ast)) {
                throw new ParseException("Failed to parse PostgreSQL query: {$sql}");
            }

            return $this->convertToUnifiedAst($ast[0]);
        } catch (\Exception $e) {
            throw new ParseException("Failed to parse PostgreSQL query: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Convert pg_query node to array recursively.
     *
     * @param mixed $node
     * @return array<string, mixed>
     */
    private function convertNodeToArray(mixed $node): array
    {
        if (is_object($node)) {
            $result = [];
            $reflection = new \ReflectionObject($node);

            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $methodName = $method->getName();

                // Only process getter methods
                if (str_starts_with($methodName, 'get') && $method->getNumberOfParameters() === 0) {
                    $propertyName = lcfirst(substr($methodName, 3));

                    try {
                        $value = $method->invoke($node);

                        if ($value !== null) {
                            if (is_object($value)) {
                                $result[$propertyName] = $this->convertNodeToArray($value);
                            } elseif (is_array($value)) {
                                $result[$propertyName] = array_map(
                                    fn ($item) => is_object($item) ? $this->convertNodeToArray($item) : $item,
                                    $value,
                                );
                            } else {
                                $result[$propertyName] = $value;
                            }
                        }
                    } catch (\Exception $e) {
                        // Skip methods that throw exceptions
                        continue;
                    }
                }
            }

            // Get class name for type identification
            $className = get_class($node);
            $shortClassName = substr($className, strrpos($className, '\\') + 1);
            $result['_nodeType'] = $shortClassName;

            return $result;
        }

        return is_array($node) ? $node : ['value' => $node];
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

        // Determine query type based on node type
        $nodeType = $parsed['_nodeType'] ?? '';

        if ($nodeType === 'SelectStmt') {
            $result['type'] = 'SELECT';
            $result = array_merge($result, $this->convertSelectStmt($parsed));
        } elseif ($nodeType === 'InsertStmt') {
            $result['type'] = 'INSERT';
        } elseif ($nodeType === 'UpdateStmt') {
            $result['type'] = 'UPDATE';
        } elseif ($nodeType === 'DeleteStmt') {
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
