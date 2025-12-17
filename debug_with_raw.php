<?php

require_once __DIR__ . '/vendor/autoload.php';

use PHPSQLParser\PHPSQLParser;

$parser = new PHPSQLParser();

$sql = 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte';
echo "SQL: $sql\n\n";

$parsed = $parser->parse($sql);

echo "Raw PHPSQLParser output:\n";
print_r($parsed);
