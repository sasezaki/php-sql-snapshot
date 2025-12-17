<?php

require_once __DIR__ . '/vendor/autoload.php';

use PHPSQLParser\PHPSQLParser;

$parser = new PHPSQLParser();

$sqls = [
    'WITH cte AS MATERIALIZED (SELECT id FROM users) SELECT * FROM cte',
    'WITH cte AS NOT MATERIALIZED (SELECT id FROM users) SELECT * FROM cte',
];

foreach ($sqls as $sql) {
    echo "SQL: $sql\n\n";

    try {
        $parsed = $parser->parse($sql);
        echo "Parsed:\n";
        print_r($parsed);
    } catch (\Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }

    echo "\n" . str_repeat('=', 80) . "\n\n";
}
