<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Parser;

use PHPSQLParser\PHPSQLParser;
use PhpSqlSnapshot\Exception\ParseException;

class PostgreSqlParser implements ParserInterface
{
    private PHPSQLParser $parser;

    private string $originalSql = '';

    public function __construct()
    {
        $this->parser = new PHPSQLParser();
    }

    public function parse(string $sql): array
    {
        try {
            $this->originalSql = $sql;
            $parsed = $this->parser->parse($sql);

            if (!is_array($parsed) || empty($parsed)) {
                throw new ParseException("Failed to parse PostgreSQL query: {$sql}");
            }

            return $this->convertToUnifiedAst($parsed);
        } catch (\Exception $e) {
            throw new ParseException("Failed to parse PostgreSQL query: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Convert PHPSQLParser output to unified AST format.
     *
     * @param array<string, mixed> $parsed
     * @return array<string, mixed>
     */
    private function convertToUnifiedAst(array $parsed): array
    {
        $result = [];

        // Handle WITH clause (CTE)
        if (isset($parsed['WITH']) && is_array($parsed['WITH'])) {
            $result['with'] = $this->convertWithClause($parsed['WITH']);
        }

        // Handle UNION queries
        if (isset($parsed['UNION']) || isset($parsed['UNION ALL'])) {
            $unionType = isset($parsed['UNION ALL']) ? 'UNION ALL' : 'UNION';
            $queries = $parsed[$unionType] ?? [];

            if (!is_array($queries)) {
                throw new ParseException('Invalid UNION structure');
            }

            $result['type'] = $unionType;
            $result['queries'] = [];

            // Extract ORDER BY from parser quirk (stored in key '0')
            $topLevelOrder = null;
            if (isset($parsed['0']['ORDER']) && is_array($parsed['0']['ORDER'])) {
                $topLevelOrder = $parsed['0']['ORDER'];
            }

            // Extract LIMIT - can be in key '0' (with ORDER BY) or in last query
            $topLevelLimit = null;
            if (isset($parsed['0']['LIMIT']) && is_array($parsed['0']['LIMIT'])) {
                $topLevelLimit = $parsed['0']['LIMIT'];
            } else {
                $lastQueryIndex = count($queries) - 1;
                if (isset($queries[$lastQueryIndex]['LIMIT']) && is_array($queries[$lastQueryIndex]['LIMIT'])) {
                    $topLevelLimit = $queries[$lastQueryIndex]['LIMIT'];
                    // Remove LIMIT from last query as it belongs to UNION level
                    unset($queries[$lastQueryIndex]['LIMIT']);
                }
            }

            foreach ($queries as $query) {
                if (!is_array($query)) {
                    throw new ParseException('Invalid UNION query structure');
                }
                $result['queries'][] = $this->convertToUnifiedAst($query);
            }

            // Add ORDER BY at UNION level if found
            if ($topLevelOrder !== null) {
                $result['orderBy'] = $this->convertOrderByClause($topLevelOrder);
            } elseif (isset($parsed['ORDER']) && is_array($parsed['ORDER'])) {
                $result['orderBy'] = $this->convertOrderByClause($parsed['ORDER']);
            }

            // Add LIMIT at UNION level if found
            if ($topLevelLimit !== null) {
                $result['limit'] = $this->convertLimitClause($topLevelLimit);
            } elseif (isset($parsed['LIMIT']) && is_array($parsed['LIMIT'])) {
                $result['limit'] = $this->convertLimitClause($parsed['LIMIT']);
            }

            return $result;
        }

        // Determine query type
        if (isset($parsed['SELECT'])) {
            $result['type'] = 'SELECT';
            if (is_array($parsed['SELECT'])) {
                $result['select'] = $this->convertSelectClause($parsed['SELECT']);
            }
        } elseif (isset($parsed['INSERT'])) {
            $result['type'] = 'INSERT';
        } elseif (isset($parsed['UPDATE'])) {
            $result['type'] = 'UPDATE';
        } elseif (isset($parsed['DELETE'])) {
            $result['type'] = 'DELETE';
        }

        // Convert FROM clause
        if (isset($parsed['FROM']) && is_array($parsed['FROM'])) {
            $result['from'] = $this->convertFromClause($parsed['FROM']);
        }

        // Convert WHERE clause
        if (isset($parsed['WHERE']) && is_array($parsed['WHERE'])) {
            $result['where'] = $this->convertWhereClause($parsed['WHERE']);
        }

        // Convert ORDER BY clause
        if (isset($parsed['ORDER']) && is_array($parsed['ORDER'])) {
            $result['orderBy'] = $this->convertOrderByClause($parsed['ORDER']);
        }

        // Convert GROUP BY clause
        if (isset($parsed['GROUP']) && is_array($parsed['GROUP'])) {
            $result['groupBy'] = $this->convertGroupByClause($parsed['GROUP']);
        }

        // Convert LIMIT clause
        if (isset($parsed['LIMIT']) && is_array($parsed['LIMIT'])) {
            $result['limit'] = $this->convertLimitClause($parsed['LIMIT']);
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $select
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param array<int, array<string, mixed>> $from
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param array<int, array<string, mixed>> $where
     * @return array<int, array<string, mixed>>
     */
    private function convertWhereClause(array $where): array
    {
        // PHPSQLParser returns WHERE clause as a flat array
        // We need to convert it to a tree structure
        $tree = $this->buildExpressionTree($where);

        return [$tree];
    }

    /**
     * Build expression tree from flat array of tokens.
     *
     * @param array<int, array<string, mixed>> $tokens
     * @return array<string, mixed>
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
            if (isset($token['expr_type']) && $token['expr_type'] === 'operator') {
                $baseExpr = $token['base_expr'] ?? '';
                if (is_string($baseExpr) && in_array(strtoupper($baseExpr), ['AND', 'OR'])) {
                    $andOrIndices[] = ['index' => $index, 'operator' => strtoupper($baseExpr)];
                }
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
                    if (isset($token['expr_type']) && $token['expr_type'] === 'operator') {
                        $baseExpr = $token['base_expr'] ?? '';
                        if (is_string($baseExpr) && strtoupper($baseExpr) === $currentOperator) {
                            $nextAndOrIndex = $i;
                            break;
                        }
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
            if (isset($token['expr_type']) && $token['expr_type'] === 'operator') {
                $baseExpr = $token['base_expr'] ?? '';
                if (is_string($baseExpr) && !in_array(strtoupper($baseExpr), ['AND', 'OR'])) {
                    $comparisonIndices[] = ['index' => $index, 'operator' => $baseExpr];
                }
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

        // Multiple tokens without operators - wrap them in a container
        $converted = $this->convertExpressionList($tokens);

        return [
            'type' => 'expression',
            'value' => '',
            'children' => $converted,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $orderBy
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param array<int, array<string, mixed>> $groupBy
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param array<int, array<string, mixed>> $limit
     * @return array<int, array<string, mixed>>
     */
    private function convertLimitClause(array $limit): array
    {
        $result = [];

        // Handle UNION LIMIT format: ['offset' => '', 'rowcount' => '10']
        if (isset($limit['rowcount'])) {
            $result[] = [
                'type' => 'limit',
                'value' => $limit['rowcount'],
                'offset' => $limit['offset'] ?? '',
            ];

            return $result;
        }

        // Handle standard LIMIT format: array of items
        foreach ($limit as $item) {
            $node = [
                'type' => 'limit',
                'value' => $item['base_expr'] ?? '',
            ];

            $result[] = $node;
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $expressions
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param array<int, array<string, mixed>> $subTree
     * @return array<int, array<string, mixed>>
     */
    private function convertSubTree(array $subTree): array
    {
        return $this->convertExpressionList($subTree);
    }

    /**
     * @param array<string, mixed> $item
     */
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

    /**
     * Convert WITH clause (Common Table Expression).
     *
     * @param array<int, array<string, mixed>> $with
     * @return array<int, array<string, mixed>>
     */
    private function convertWithClause(array $with): array
    {
        $result = [];

        foreach ($with as $cte) {
            if (!is_array($cte) || !isset($cte['sub_tree']) || !is_array($cte['sub_tree'])) {
                continue;
            }

            $cteData = [
                'type' => 'cte',
                'name' => '',
                'query' => [],
                'materialized' => null,
            ];

            $cteName = '';
            $hasMaterialized = false;
            $hasNotMaterialized = false;

            // Extract CTE name and detect MATERIALIZED keyword
            foreach ($cte['sub_tree'] as $item) {
                if (!is_array($item)) {
                    continue;
                }

                if (isset($item['expr_type']) && $item['expr_type'] === 'temporary-table' && isset($item['name'])) {
                    $cteData['name'] = $item['name'];
                    $cteName = $item['name'];
                }

                // Check if this is a bracket_expression with MATERIALIZED or NOT
                if (isset($item['expr_type']) && $item['expr_type'] === 'bracket_expression') {
                    $baseExpr = $item['base_expr'] ?? '';

                    if ($baseExpr === 'MATERIALIZED') {
                        $hasMaterialized = true;
                    } elseif ($baseExpr === 'NOT') {
                        $hasNotMaterialized = true;
                    } elseif (isset($item['sub_tree']) && is_array($item['sub_tree'])) {
                        // Standard case: bracket contains the query
                        $cteData['query'] = $this->convertToUnifiedAst($item['sub_tree']);
                    }
                }
            }

            // Handle MATERIALIZED case - parser doesn't capture the query, so extract from original SQL
            if (($hasMaterialized || $hasNotMaterialized) && empty($cteData['query']) && !empty($cteName)) {
                $keyword = $hasNotMaterialized ? 'NOT\s+MATERIALIZED' : 'MATERIALIZED';
                // Extract the CTE query from original SQL
                // Pattern: WITH ctename AS [NOT] MATERIALIZED (query) [rest]
                $pattern = '/\b' . preg_quote($cteName, '/') . '\s+AS\s+' . $keyword . '\s*\(((?:[^()]|\((?:[^()]|\([^()]*\))*\))*)\)/is';

                if (preg_match($pattern, $this->originalSql, $matches)) {
                    $queryStr = $matches[1];

                    // Parse the extracted query
                    try {
                        $subParsed = $this->parser->parse($queryStr);
                        if (is_array($subParsed) && !empty($subParsed)) {
                            $cteData['query'] = $this->convertToUnifiedAst($subParsed);
                        }
                    } catch (\Exception $e) {
                        // If parsing fails, keep empty query
                    }
                }

                $cteData['materialized'] = $hasMaterialized ? 'MATERIALIZED' : 'NOT MATERIALIZED';
            }

            $result[] = $cteData;
        }

        return $result;
    }
}
