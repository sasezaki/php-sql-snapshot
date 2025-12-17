<?php

require_once __DIR__ . '/vendor/autoload.php';

use PHPSQLParser\PHPSQLParser;

$parser = new PHPSQLParser();

// PostgreSQLの正しいMATERIALIZED構文を試す
$sqls = [
    'Standard CTE' => 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte',
    'Try 1: MATERIALIZED outside' => 'WITH cte AS MATERIALIZED (SELECT id FROM users) SELECT * FROM cte',
    'Try 2: MATERIALIZED inside' => 'WITH cte AS (MATERIALIZED SELECT id FROM users) SELECT * FROM cte',
    'Try 3: Different spacing' => 'WITH cte AS(MATERIALIZED (SELECT id FROM users)) SELECT * FROM cte',
];

foreach ($sqls as $name => $sql) {
    echo "=== $name ===\n";
    echo "SQL: $sql\n\n";

    try {
        $parsed = $parser->parse($sql);

        if (isset($parsed['WITH'][0]['sub_tree'])) {
            echo "WITH sub_tree structure:\n";
            foreach ($parsed['WITH'][0]['sub_tree'] as $idx => $item) {
                if (is_array($item)) {
                    echo "  [$idx] expr_type: " . ($item['expr_type'] ?? 'N/A') . "\n";
                    echo "  [$idx] base_expr: " . ($item['base_expr'] ?? 'N/A') . "\n";
                    if (isset($item['sub_tree']) && is_array($item['sub_tree'])) {
                        echo "  [$idx] has sub_tree with " . count($item['sub_tree']) . " items\n";
                        if (isset($item['sub_tree']['SELECT'])) {
                            echo "  [$idx] sub_tree contains SELECT\n";
                        }
                    } elseif (isset($item['sub_tree'])) {
                        echo "  [$idx] sub_tree is: " . var_export($item['sub_tree'], true) . "\n";
                    }
                    echo "\n";
                }
            }
        }

        echo "✓ Parsed successfully\n";
    } catch (\Exception $e) {
        echo "✗ Error: " . $e->getMessage() . "\n";
    }

    echo "\n" . str_repeat('=', 80) . "\n\n";
}
