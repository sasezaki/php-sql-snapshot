<?php

require_once __DIR__ . '/vendor/autoload.php';

use PhpSqlSnapshot\Parser\MySqlParser;

$parser = new MySqlParser();

$sql = 'WITH cte AS (SELECT id FROM users) SELECT * FROM cte';
echo "SQL: $sql\n\n";

$ast = $parser->parse($sql);

echo "Full AST:\n";
print_r($ast);
