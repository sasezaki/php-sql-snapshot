<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Parser;

use PHPSQLParser\PHPSQLParser;
use PhpSqlSnapshot\Exception\ParseException;

class MySqlParser implements ParserInterface
{
    private PHPSQLParser $parser;

    public function __construct()
    {
        $this->parser = new PHPSQLParser();
    }

    public function parse(string $sql): array
    {
        try {
            $parsed = $this->parser->parse($sql);

            if (!is_array($parsed) || empty($parsed)) {
                throw new ParseException("Failed to parse MySQL query: {$sql}");
            }

            return $this->convertToUnifiedAst($parsed);
        } catch (\Exception $e) {
            throw new ParseException("Failed to parse MySQL query: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Convert PHPSQLParser output to unified AST format.
     */
    private function convertToUnifiedAst(array $parsed): array
    {
        $result = [];

        // Determine query type
        if (isset($parsed['SELECT'])) {
            $result['type'] = 'SELECT';
            $result['select'] = $this->convertSelectClause($parsed['SELECT']);
        } elseif (isset($parsed['INSERT'])) {
            $result['type'] = 'INSERT';
        } elseif (isset($parsed['UPDATE'])) {
            $result['type'] = 'UPDATE';
        } elseif (isset($parsed['DELETE'])) {
            $result['type'] = 'DELETE';
        }

        // Convert FROM clause
        if (isset($parsed['FROM'])) {
            $result['from'] = $this->convertFromClause($parsed['FROM']);
        }

        // Convert WHERE clause
        if (isset($parsed['WHERE'])) {
            $result['where'] = $this->convertWhereClause($parsed['WHERE']);
        }

        // Convert ORDER BY clause
        if (isset($parsed['ORDER'])) {
            $result['orderBy'] = $this->convertOrderByClause($parsed['ORDER']);
        }

        // Convert GROUP BY clause
        if (isset($parsed['GROUP'])) {
            $result['groupBy'] = $this->convertGroupByClause($parsed['GROUP']);
        }

        // Convert LIMIT clause
        if (isset($parsed['LIMIT'])) {
            $result['limit'] = $this->convertLimitClause($parsed['LIMIT']);
        }

        return $result;
    }

    private function convertSelectClause(array $select): array
    {
        $result = [];

        foreach ($select as $item) {
            $node = [
                'type' => $this->determineNodeType($item),
                'value' => $item['base_expr'] ?? '',
            ];

            if (isset($item['alias'])) {
                $node['alias'] = is_array($item['alias']) ? $item['alias']['name'] : $item['alias'];
            }

            if (isset($item['sub_tree']) && is_array($item['sub_tree'])) {
                $node['children'] = $this->convertSubTree($item['sub_tree']);
            }

            $result[] = $node;
        }

        return $result;
    }

    private function convertFromClause(array $from): array
    {
        $result = [];

        foreach ($from as $item) {
            $node = [
                'type' => 'table',
                'value' => $item['table'] ?? $item['base_expr'] ?? '',
            ];

            if (isset($item['alias'])) {
                $node['alias'] = is_array($item['alias']) ? $item['alias']['name'] : $item['alias'];
            }

            $result[] = $node;
        }

        return $result;
    }

    private function convertWhereClause(array $where): array
    {
        // PHPSQLParser returns WHERE clause as a flat array
        // We need to convert it to a tree structure
        $tree = $this->buildExpressionTree($where);

        return [$tree];
    }

    /**
     * Build expression tree from flat array of tokens.
     */
    private function buildExpressionTree(array $tokens): array
    {
        // Handle empty case
        if (empty($tokens)) {
            return [];
        }

        // Find AND/OR operators (lowest precedence)
        $andOrIndices = [];
        foreach ($tokens as $index => $token) {
            if (isset($token['expr_type']) && $token['expr_type'] === 'operator' &&
                in_array(strtoupper($token['base_expr'] ?? ''), ['AND', 'OR'])) {
                $andOrIndices[] = ['index' => $index, 'operator' => strtoupper($token['base_expr'])];
            }
        }

        // If we found AND/OR, split by the first AND (or OR if no AND)
        if (!empty($andOrIndices)) {
            $splitPoint = $andOrIndices[0];
            $operator = $splitPoint['operator'];
            $index = $splitPoint['index'];

            $leftTokens = array_slice($tokens, 0, $index);
            $rightTokens = array_slice($tokens, $index + 1);

            // Group all consecutive AND/OR operations
            $children = [];
            $children[] = $this->buildExpressionTree($leftTokens);

            // Keep splitting by the same operator
            $currentOperator = $operator;
            $remainingTokens = $rightTokens;

            while (!empty($remainingTokens)) {
                $nextAndOrIndex = null;
                foreach ($remainingTokens as $i => $token) {
                    if (isset($token['expr_type']) && $token['expr_type'] === 'operator' &&
                        strtoupper($token['base_expr'] ?? '') === $currentOperator) {
                        $nextAndOrIndex = $i;
                        break;
                    }
                }

                if ($nextAndOrIndex !== null && is_int($nextAndOrIndex)) {
                    $leftPart = array_slice($remainingTokens, 0, $nextAndOrIndex);
                    $children[] = $this->buildExpressionTree($leftPart);
                    $remainingTokens = array_slice($remainingTokens, $nextAndOrIndex + 1);
                } else {
                    $children[] = $this->buildExpressionTree($remainingTokens);
                    break;
                }
            }

            return [
                'type' => 'operator',
                'operator' => $operator,
                'value' => $operator,
                'children' => $children,
            ];
        }

        // Find comparison operators (=, >, <, etc.)
        $comparisonIndices = [];
        foreach ($tokens as $index => $token) {
            if (isset($token['expr_type']) && $token['expr_type'] === 'operator' &&
                !in_array(strtoupper($token['base_expr'] ?? ''), ['AND', 'OR'])) {
                $comparisonIndices[] = ['index' => $index, 'operator' => $token['base_expr']];
            }
        }

        if (!empty($comparisonIndices)) {
            $splitPoint = $comparisonIndices[0];
            $index = $splitPoint['index'];
            $operator = $splitPoint['operator'];

            $leftTokens = array_slice($tokens, 0, $index);
            $rightTokens = array_slice($tokens, $index + 1);

            return [
                'type' => 'operator',
                'operator' => $operator,
                'value' => $operator,
                'children' => [
                    $this->buildExpressionTree($leftTokens),
                    $this->buildExpressionTree($rightTokens),
                ],
            ];
        }

        // Base case: single token
        if (count($tokens) === 1) {
            $token = $tokens[0];

            return [
                'type' => $this->determineNodeType($token),
                'value' => $token['base_expr'] ?? '',
            ];
        }

        // Multiple tokens without operators - just convert them
        return $this->convertExpressionList($tokens);
    }

    private function convertOrderByClause(array $orderBy): array
    {
        $result = [];

        foreach ($orderBy as $item) {
            $node = [
                'type' => 'order',
                'value' => $item['base_expr'] ?? '',
                'direction' => $item['direction'] ?? 'ASC',
            ];

            $result[] = $node;
        }

        return $result;
    }

    private function convertGroupByClause(array $groupBy): array
    {
        $result = [];

        foreach ($groupBy as $item) {
            $node = [
                'type' => 'group',
                'value' => $item['base_expr'] ?? '',
            ];

            $result[] = $node;
        }

        return $result;
    }

    private function convertLimitClause(array $limit): array
    {
        $result = [];

        foreach ($limit as $item) {
            $node = [
                'type' => 'limit',
                'value' => $item['base_expr'] ?? '',
            ];

            $result[] = $node;
        }

        return $result;
    }

    private function convertExpressionList(array $expressions): array
    {
        $result = [];

        foreach ($expressions as $item) {
            $node = [
                'type' => $this->determineNodeType($item),
                'value' => $item['base_expr'] ?? '',
            ];

            if (isset($item['expr_type']) && in_array($item['expr_type'], ['operator', 'colref', 'const', 'function'])) {
                $node['type'] = $item['expr_type'];
            }

            if (isset($item['sub_tree']) && is_array($item['sub_tree'])) {
                $node['children'] = $this->convertSubTree($item['sub_tree']);
            }

            $result[] = $node;
        }

        return $result;
    }

    private function convertSubTree(array $subTree): array
    {
        return $this->convertExpressionList($subTree);
    }

    private function determineNodeType(array $item): string
    {
        if (isset($item['expr_type'])) {
            return match ($item['expr_type']) {
                'colref' => 'column',
                'const' => 'constant',
                'operator' => 'operator',
                'function' => 'function',
                'expression' => 'expression',
                default => 'unknown',
            };
        }

        return 'unknown';
    }
}
