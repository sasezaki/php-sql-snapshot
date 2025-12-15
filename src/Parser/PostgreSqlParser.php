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

    private function convertSelectStmt(array $stmt): array
    {
        $result = [];

        // Convert target list (SELECT clause)
        if (isset($stmt['targetList'])) {
            $result['select'] = $this->convertTargetList($stmt['targetList']);
        }

        // Convert FROM clause
        if (isset($stmt['fromClause'])) {
            $result['from'] = $this->convertFromClause($stmt['fromClause']);
        }

        // Convert WHERE clause
        if (isset($stmt['whereClause'])) {
            $result['where'] = $this->convertWhereClause($stmt['whereClause']);
        }

        // Convert ORDER BY clause
        if (isset($stmt['sortClause'])) {
            $result['orderBy'] = $this->convertSortClause($stmt['sortClause']);
        }

        // Convert GROUP BY clause
        if (isset($stmt['groupClause'])) {
            $result['groupBy'] = $this->convertGroupClause($stmt['groupClause']);
        }

        // Convert LIMIT clause
        if (isset($stmt['limitCount'])) {
            $result['limit'] = $this->convertLimitClause($stmt['limitCount']);
        }

        return $result;
    }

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

            if (isset($target['val'])) {
                $node['children'] = [$this->convertExpression($target['val'])];
            }

            $result[] = $node;
        }

        return $result;
    }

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

    private function convertWhereClause(array $whereClause): array
    {
        return [$this->convertExpression($whereClause)];
    }

    private function convertSortClause(array $sortClause): array
    {
        $result = [];

        foreach ($sortClause as $sort) {
            $node = [
                'type' => 'order',
                'value' => $this->extractValue($sort),
                'direction' => isset($sort['sortby_dir']) ? $this->convertSortDirection($sort['sortby_dir']) : 'ASC',
            ];

            $result[] = $node;
        }

        return $result;
    }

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

    private function convertLimitClause(array $limitClause): array
    {
        return [
            [
                'type' => 'limit',
                'value' => $this->extractValue($limitClause),
            ],
        ];
    }

    private function convertExpression(array $expr): array
    {
        $nodeType = $expr['_nodeType'] ?? '';

        $node = [
            'type' => $this->mapNodeTypeToUnified($nodeType),
            'value' => $this->extractValue($expr),
        ];

        // Handle operators
        if ($nodeType === 'A_Expr' && isset($expr['name'])) {
            $node['type'] = 'operator';
            $node['operator'] = $this->extractOperator($expr['name']);

            $children = [];
            if (isset($expr['lexpr'])) {
                $children[] = $this->convertExpression($expr['lexpr']);
            }
            if (isset($expr['rexpr'])) {
                $children[] = $this->convertExpression($expr['rexpr']);
            }

            if (!empty($children)) {
                $node['children'] = $children;
            }
        }

        // Handle boolean expressions (AND, OR)
        if ($nodeType === 'BoolExpr' && isset($expr['args'])) {
            $node['type'] = 'operator';
            $node['operator'] = $this->extractBoolOperator($expr);
            $node['children'] = array_map(
                fn ($arg) => $this->convertExpression($arg),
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

    private function extractValue(array $node): string
    {
        $nodeType = $node['_nodeType'] ?? '';

        if ($nodeType === 'ColumnRef' && isset($node['fields'])) {
            return $this->extractColumnName($node['fields']);
        }

        if ($nodeType === 'A_Const' && isset($node['val'])) {
            return $this->extractConstantValue($node['val']);
        }

        if (isset($node['val'])) {
            return $this->extractValue($node['val']);
        }

        return '';
    }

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

    private function extractConstantValue(array $val): string
    {
        if (isset($val['ival'])) {
            return (string) $val['ival'];
        }
        if (isset($val['str'])) {
            return $val['str'];
        }

        return '';
    }

    private function extractTableName(array $from): string
    {
        if (isset($from['relname'])) {
            return $from['relname'];
        }

        return '';
    }

    private function extractOperator(array $name): string
    {
        if (isset($name[0]['str'])) {
            return $name[0]['str'];
        }

        return '';
    }

    private function extractBoolOperator(array $expr): string
    {
        if (isset($expr['boolop'])) {
            return match ($expr['boolop']) {
                0 => 'AND',
                1 => 'OR',
                2 => 'NOT',
                default => 'UNKNOWN',
            };
        }

        return 'UNKNOWN';
    }

    private function convertSortDirection(int $direction): string
    {
        return match ($direction) {
            0 => 'ASC',
            1 => 'DESC',
            default => 'ASC',
        };
    }
}
