<?php

require_once __DIR__ . '/vendor/autoload.php';

use PhpSqlSnapshot\Parser\MySqlParser;
use PhpSqlSnapshot\Parser\PostgreSqlParser;

$mysqlParser = new MySqlParser();
$pgsqlParser = new PostgreSqlParser();

echo "=== Testing WITH (CTE) Support ===\n\n";

$withTests = [
    // MySQL WITH
    'MySQL: Simple WITH' => [
        'sql' => 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte',
        'parser' => 'mysql',
    ],
    'MySQL: WITH multiple CTEs' => [
        'sql' => 'WITH cte1 AS (SELECT id FROM users), cte2 AS (SELECT id FROM admins) SELECT * FROM cte1 UNION SELECT * FROM cte2',
        'parser' => 'mysql',
    ],
    'MySQL: Recursive WITH' => [
        'sql' => 'WITH RECURSIVE cte AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM cte WHERE n < 5) SELECT * FROM cte',
        'parser' => 'mysql',
    ],
    'MySQL: WITH in subquery' => [
        'sql' => 'WITH cte AS (SELECT id, name FROM users WHERE active = 1) SELECT * FROM cte WHERE id > 10',
        'parser' => 'mysql',
    ],

    // PostgreSQL WITH
    'PostgreSQL: Simple WITH' => [
        'sql' => 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: WITH multiple CTEs' => [
        'sql' => 'WITH cte1 AS (SELECT id FROM users), cte2 AS (SELECT id FROM admins) SELECT * FROM cte1 UNION SELECT * FROM cte2',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: Recursive WITH' => [
        'sql' => 'WITH RECURSIVE cte AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM cte WHERE n < 5) SELECT * FROM cte',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: WITH MATERIALIZED' => [
        'sql' => 'WITH cte AS MATERIALIZED (SELECT id FROM users) SELECT * FROM cte',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: WITH NOT MATERIALIZED' => [
        'sql' => 'WITH cte AS NOT MATERIALIZED (SELECT id FROM users) SELECT * FROM cte',
        'parser' => 'postgresql',
    ],
];

$results = [
    'mysql' => ['supported' => [], 'unsupported' => []],
    'postgresql' => ['supported' => [], 'unsupported' => []],
];

foreach ($withTests as $name => $test) {
    $parser = $test['parser'] === 'mysql' ? $mysqlParser : $pgsqlParser;
    $parserType = $test['parser'];

    echo "--- $name ---\n";
    echo "SQL: {$test['sql']}\n";

    try {
        $ast = $parser->parse($test['sql']);
        if (!empty($ast)) {
            $results[$parserType]['supported'][] = $name;
            echo "✓ SUPPORTED\n";
            echo "AST type: " . ($ast['type'] ?? 'unknown') . "\n";
        } else {
            $results[$parserType]['unsupported'][] = $name;
            echo "✗ Empty AST\n";
        }
    } catch (\Exception $e) {
        $results[$parserType]['unsupported'][] = $name;
        echo "✗ ERROR: {$e->getMessage()}\n";
    }

    echo "\n";
}

echo "\n=== Summary ===\n\n";
echo "MySQL WITH Support:\n";
echo "  Supported: " . count($results['mysql']['supported']) . "\n";
echo "  Unsupported: " . count($results['mysql']['unsupported']) . "\n";
echo "\n";
echo "PostgreSQL WITH Support:\n";
echo "  Supported: " . count($results['postgresql']['supported']) . "\n";
echo "  Unsupported: " . count($results['postgresql']['unsupported']) . "\n";

if (!empty($results['mysql']['unsupported'])) {
    echo "\nMySQL Unsupported:\n";
    foreach ($results['mysql']['unsupported'] as $item) {
        echo "  - $item\n";
    }
}

if (!empty($results['postgresql']['unsupported'])) {
    echo "\nPostgreSQL Unsupported:\n";
    foreach ($results['postgresql']['unsupported'] as $item) {
        echo "  - $item\n";
    }
}
