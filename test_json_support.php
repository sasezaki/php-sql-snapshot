<?php

require_once __DIR__ . '/vendor/autoload.php';

use PhpSqlSnapshot\Parser\MySqlParser;
use PhpSqlSnapshot\Parser\PostgreSqlParser;

$mysqlParser = new MySqlParser();
$pgsqlParser = new PostgreSqlParser();

echo "=== Testing JSON Support ===\n\n";

$jsonTests = [
    // MySQL JSON functions
    'MySQL: JSON_EXTRACT' => [
        'sql' => 'SELECT JSON_EXTRACT(data, "$.name") FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_OBJECT' => [
        'sql' => 'SELECT JSON_OBJECT("id", id, "name", name) FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_ARRAY' => [
        'sql' => 'SELECT JSON_ARRAY(id, name, email) FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_CONTAINS' => [
        'sql' => 'SELECT id FROM users WHERE JSON_CONTAINS(tags, \'["admin"]\', \'$\')',
        'parser' => 'mysql',
    ],
    'MySQL: -> operator' => [
        'sql' => 'SELECT data->"$.name" FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: ->> operator' => [
        'sql' => 'SELECT data->>"$.name" FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_SEARCH' => [
        'sql' => 'SELECT JSON_SEARCH(data, "one", "test") FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_SET' => [
        'sql' => 'SELECT JSON_SET(data, "$.name", "John") FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_INSERT' => [
        'sql' => 'SELECT JSON_INSERT(data, "$.age", 25) FROM users',
        'parser' => 'mysql',
    ],
    'MySQL: JSON_REMOVE' => [
        'sql' => 'SELECT JSON_REMOVE(data, "$.temp") FROM users',
        'parser' => 'mysql',
    ],

    // PostgreSQL JSON functions
    'PostgreSQL: -> operator (field)' => [
        'sql' => 'SELECT data->\'name\' FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: ->> operator (text)' => [
        'sql' => 'SELECT data->>\'name\' FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: #> operator (path)' => [
        'sql' => 'SELECT data#>\'{address,city}\' FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: #>> operator (path text)' => [
        'sql' => 'SELECT data#>>\'{address,city}\' FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: json_extract_path' => [
        'sql' => 'SELECT json_extract_path(data, \'name\') FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: json_agg' => [
        'sql' => 'SELECT json_agg(name) FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: jsonb_build_object' => [
        'sql' => 'SELECT jsonb_build_object(\'id\', id, \'name\', name) FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: jsonb_array_elements' => [
        'sql' => 'SELECT jsonb_array_elements(tags) FROM users',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: @> operator (contains)' => [
        'sql' => 'SELECT id FROM users WHERE tags @> \'["admin"]\'',
        'parser' => 'postgresql',
    ],
    'PostgreSQL: ? operator (key exists)' => [
        'sql' => 'SELECT id FROM users WHERE data ? \'name\'',
        'parser' => 'postgresql',
    ],

    // Common scenarios
    'MySQL: JSON in WHERE' => [
        'sql' => 'SELECT id FROM users WHERE JSON_EXTRACT(data, "$.active") = true',
        'parser' => 'mysql',
    ],
    'PostgreSQL: JSON in WHERE' => [
        'sql' => 'SELECT id FROM users WHERE data->>\'active\' = \'true\'',
        'parser' => 'postgresql',
    ],
];

$results = [
    'mysql' => ['supported' => [], 'unsupported' => []],
    'postgresql' => ['supported' => [], 'unsupported' => []],
];

foreach ($jsonTests as $name => $test) {
    $parser = $test['parser'] === 'mysql' ? $mysqlParser : $pgsqlParser;
    $parserType = $test['parser'];

    echo "--- $name ---\n";
    echo "SQL: {$test['sql']}\n";

    try {
        $ast = $parser->parse($test['sql']);
        if (!empty($ast)) {
            $results[$parserType]['supported'][] = $name;
            echo "✓ SUPPORTED\n";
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
echo "MySQL JSON Support:\n";
echo "  Supported: " . count($results['mysql']['supported']) . "\n";
echo "  Unsupported: " . count($results['mysql']['unsupported']) . "\n";
echo "\n";
echo "PostgreSQL JSON Support:\n";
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
