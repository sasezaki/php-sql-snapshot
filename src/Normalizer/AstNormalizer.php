<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Normalizer;

class AstNormalizer
{
    /** @var array<string, string> */
    private array $valueCache = [];

    /**
     * Normalize AST for comparison.
     *
     * This method applies the following normalizations:
     * - Sorts WHERE clause conditions (preserving AND/OR grouping)
     * - Sorts SELECT clause columns alphabetically
     * - Normalizes whitespace and case
     * - Removes formatting differences
     *
     * @param array<string, mixed> $ast
     * @return array<string, mixed>
     */
    public function normalize(array $ast): array
    {
        $normalized = $ast;

        // Handle UNION queries - normalize each query separately
        if (isset($normalized['type']) && in_array($normalized['type'], ['UNION', 'UNION ALL'], true)) {
            if (isset($normalized['queries']) && is_array($normalized['queries'])) {
                // Normalize each query
                $normalized['queries'] = array_map(
                    fn (array $query) => $this->normalize($query),
                    $normalized['queries'],
                );

                // Sort UNION queries for consistent comparison
                // This allows queries to be in any order while still matching
                $this->sortUnionQueries($normalized['queries']);
            }

            // Normalize top-level ORDER BY and LIMIT if present
            if (isset($normalized['orderBy']) && is_array($normalized['orderBy'])) {
                $normalized['orderBy'] = $this->normalizeOrderByClause($normalized['orderBy']);
            }

            return $normalized;
        }

        // Normalize SELECT clause
        if (isset($normalized['select']) && is_array($normalized['select'])) {
            $normalized['select'] = $this->normalizeSelectClause($normalized['select']);
        }

        // Normalize WHERE clause
        if (isset($normalized['where']) && is_array($normalized['where'])) {
            $normalized['where'] = $this->normalizeWhereClause($normalized['where']);
        }

        // Normalize FROM clause
        if (isset($normalized['from']) && is_array($normalized['from'])) {
            $normalized['from'] = $this->normalizeFromClause($normalized['from']);
        }

        // Normalize ORDER BY clause
        if (isset($normalized['orderBy']) && is_array($normalized['orderBy'])) {
            $normalized['orderBy'] = $this->normalizeOrderByClause($normalized['orderBy']);
        }

        // Normalize GROUP BY clause
        if (isset($normalized['groupBy']) && is_array($normalized['groupBy'])) {
            $normalized['groupBy'] = $this->normalizeGroupByClause($normalized['groupBy']);
        }

        return $normalized;
    }

    /**
     * Normalize SELECT clause by sorting columns.
     *
     * @param array<int, array<string, mixed>> $select
     * @return array<int, array<string, mixed>>
     */
    private function normalizeSelectClause(array $select): array
    {
        $normalized = array_map(
            fn ($node) => $this->normalizeNode($node),
            $select,
        );

        // Pre-compute normalized values to avoid repeated normalization during sort
        $normalizedWithKeys = [];
        foreach ($normalized as $key => $node) {
            $normalizedWithKeys[$key] = [
                'node' => $node,
                'sortKey' => $this->normalizeValue($node['value'] ?? ''),
            ];
        }

        // Sort by precomputed normalized value for consistent comparison
        usort($normalizedWithKeys, fn ($a, $b) => strcmp($a['sortKey'], $b['sortKey']));

        // Extract just the nodes
        return array_map(fn ($item) => $item['node'], $normalizedWithKeys);
    }

    /**
     * Normalize WHERE clause by sorting conditions within AND groups.
     *
     * This preserves the logical structure (AND/OR precedence) while
     * making the order of conditions within the same group consistent.
     *
     * @param array<int, array<string, mixed>> $where
     * @return array<int, array<string, mixed>>
     */
    private function normalizeWhereClause(array $where): array
    {
        return array_map(
            fn ($node) => $this->normalizeWhereNode($node),
            $where,
        );
    }

    /**
     * Normalize a WHERE clause node recursively.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function normalizeWhereNode(array $node): array
    {
        $normalized = $this->normalizeNode($node);

        // If this is an AND/OR operator, normalize and sort children
        if (isset($normalized['children']) && is_array($normalized['children'])) {
            $normalized['children'] = array_map(
                fn ($child) => $this->normalizeWhereNode($child),
                $normalized['children'],
            );

            // Sort children within AND groups to make order-independent
            if ($this->isAndOperator($normalized)) {
                usort($normalized['children'], function ($a, $b) {
                    return strcmp(
                        $this->serializeNode($a),
                        $this->serializeNode($b),
                    );
                });
            }

            // Sort children of commutative operators (=) to make order-independent
            if ($this->isCommutativeOperator($normalized)) {
                usort($normalized['children'], function ($a, $b) {
                    return strcmp(
                        $this->serializeNode($a),
                        $this->serializeNode($b),
                    );
                });
            }
        }

        return $normalized;
    }

    /**
     * Normalize FROM clause.
     *
     * @param array<int, array<string, mixed>> $from
     * @return array<int, array<string, mixed>>
     */
    private function normalizeFromClause(array $from): array
    {
        return array_map(
            fn ($node) => $this->normalizeNode($node),
            $from,
        );
    }

    /**
     * Normalize ORDER BY clause.
     *
     * @param array<int, array<string, mixed>> $orderBy
     * @return array<int, array<string, mixed>>
     */
    private function normalizeOrderByClause(array $orderBy): array
    {
        return array_map(
            fn ($node) => $this->normalizeNode($node),
            $orderBy,
        );
    }

    /**
     * Normalize GROUP BY clause.
     *
     * @param array<int, array<string, mixed>> $groupBy
     * @return array<int, array<string, mixed>>
     */
    private function normalizeGroupByClause(array $groupBy): array
    {
        return array_map(
            fn ($node) => $this->normalizeNode($node),
            $groupBy,
        );
    }

    /**
     * Normalize a single node.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function normalizeNode(array $node): array
    {
        $normalized = $node;

        // Normalize value (trim, lowercase for keywords, etc.)
        if (isset($normalized['value'])) {
            $normalized['value'] = $this->normalizeValue($normalized['value']);
        }

        // Normalize operator
        if (isset($normalized['operator'])) {
            $operator = $this->normalizeValue($normalized['operator']);
            $normalized['operator'] = strtoupper($operator);
        }

        // Normalize type
        if (isset($normalized['type'])) {
            $type = $this->normalizeValue($normalized['type']);
            $normalized['type'] = strtolower($type);
        }

        // Normalize alias
        if (isset($normalized['alias'])) {
            $normalized['alias'] = $this->normalizeValue($normalized['alias']);
        }

        // Recursively normalize children
        if (isset($normalized['children']) && is_array($normalized['children'])) {
            $normalized['children'] = array_map(
                fn ($child) => $this->normalizeNode($child),
                $normalized['children'],
            );
        }

        // Remove internal metadata fields
        unset($normalized['_nodeType']);

        return $normalized;
    }

    /**
     * Normalize a value (trim, handle whitespace, etc.)
     *
     * Uses memoization to cache normalized values for better performance.
     */
    private function normalizeValue(mixed $value): string
    {
        // Handle non-string values
        if ($value === null) {
            return '';
        }

        // Convert to string first
        $stringValue = '';
        if (is_string($value)) {
            $stringValue = $value;
        } elseif (is_int($value) || is_float($value)) {
            $stringValue = (string) $value;
        } elseif (is_bool($value)) {
            $stringValue = $value ? '1' : '';
        } elseif (is_array($value)) {
            // Arrays cannot be directly converted to strings
            return '';
        } elseif (is_object($value)) {
            if (method_exists($value, '__toString')) {
                $stringValue = (string) $value;
            } else {
                return '';
            }
        } else {
            // For other types (resources, etc.), return empty string
            return '';
        }

        // Check cache first
        if (isset($this->valueCache[$stringValue])) {
            return $this->valueCache[$stringValue];
        }

        // Trim whitespace
        $result = trim($stringValue);

        // Normalize multiple spaces to single space
        $normalized = preg_replace('/\s+/', ' ', $result);
        if ($normalized !== null) {
            $result = $normalized;
        }

        // Remove quotes around identifiers if they're just simple names
        if (preg_match('/^[`"\']([a-zA-Z_][a-zA-Z0-9_]*)[`"\']$/', $result, $matches)) {
            $result = $matches[1];
        }

        // Cache the result
        $this->valueCache[$stringValue] = $result;

        return $result;
    }

    /**
     * Check if a node represents an AND operator.
     *
     * @param array<string, mixed> $node
     */
    private function isAndOperator(array $node): bool
    {
        if (!isset($node['type']) || $node['type'] !== 'operator') {
            return false;
        }

        if (!isset($node['operator'])) {
            return false;
        }

        $operator = $this->normalizeValue($node['operator']);

        return strtoupper($operator) === 'AND';
    }

    /**
     * Check if a node represents a commutative operator (=).
     *
     * Commutative operators can have their operands swapped without changing meaning.
     * For example: a = b is the same as b = a
     *
     * @param array<string, mixed> $node
     */
    private function isCommutativeOperator(array $node): bool
    {
        return isset($node['type']) && $node['type'] === 'operator'
            && isset($node['operator']) && $node['operator'] === '=';
    }

    /**
     * Serialize a node to a string for comparison.
     *
     * @param array<string, mixed> $node
     */
    private function serializeNode(array $node): string
    {
        return json_encode($node, JSON_THROW_ON_ERROR);
    }

    /**
     * Sort UNION queries for consistent comparison.
     *
     * Sorts queries by their serialized representation to allow
     * UNION queries to be compared regardless of order.
     *
     * @param array<int, array<string, mixed>> &$queries Array of queries (passed by reference)
     */
    private function sortUnionQueries(array &$queries): void
    {
        // Create array of queries with their serialized versions for sorting
        $queriesWithHashes = array_map(
            fn (array $query) => [
                'query' => $query,
                'hash' => $this->serializeNode($query),
            ],
            $queries,
        );

        // Sort by hash
        usort($queriesWithHashes, fn ($a, $b) => strcmp($a['hash'], $b['hash']));

        // Extract sorted queries
        $queries = array_map(
            fn (array $item) => $item['query'],
            $queriesWithHashes,
        );
    }
}
