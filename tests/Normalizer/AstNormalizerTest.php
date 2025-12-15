<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Normalizer;

use PHPUnit\Framework\TestCase;
use PhpSqlSnapshot\Normalizer\AstNormalizer;

class AstNormalizerTest extends TestCase
{
    private AstNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new AstNormalizer();
    }

    public function testNormalizeSelectClauseSortsColumns(): void
    {
        $ast = [
            'type' => 'SELECT',
            'select' => [
                ['type' => 'column', 'value' => 'name'],
                ['type' => 'column', 'value' => 'id'],
                ['type' => 'column', 'value' => 'email'],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        $this->assertEquals('email', $normalized['select'][0]['value']);
        $this->assertEquals('id', $normalized['select'][1]['value']);
        $this->assertEquals('name', $normalized['select'][2]['value']);
    }

    public function testNormalizeWhereClauseSortsAndConditions(): void
    {
        $ast = [
            'type' => 'SELECT',
            'where' => [
                [
                    'type' => 'operator',
                    'operator' => 'AND',
                    'children' => [
                        ['type' => 'column', 'value' => 'role', 'operator' => '='],
                        ['type' => 'column', 'value' => 'active', 'operator' => '='],
                    ],
                ],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        // After normalization, conditions in AND group should be sorted
        $children = $normalized['where'][0]['children'];
        $this->assertEquals('active', $children[0]['value']);
        $this->assertEquals('role', $children[1]['value']);
    }

    public function testNormalizeValueTrimsWhitespace(): void
    {
        $ast = [
            'type' => 'SELECT',
            'select' => [
                ['type' => 'column', 'value' => '  name  '],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        $this->assertEquals('name', $normalized['select'][0]['value']);
    }

    public function testNormalizeOperatorUppercases(): void
    {
        $ast = [
            'type' => 'SELECT',
            'where' => [
                [
                    'type' => 'operator',
                    'operator' => 'and',
                    'children' => [],
                ],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        $this->assertEquals('AND', $normalized['where'][0]['operator']);
    }

    public function testNormalizeRemovesMetadataFields(): void
    {
        $ast = [
            'type' => 'SELECT',
            'select' => [
                [
                    'type' => 'column',
                    'value' => 'id',
                    '_nodeType' => 'ColumnRef',
                ],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        $this->assertArrayNotHasKey('_nodeType', $normalized['select'][0]);
    }

    public function testNormalizeHandlesNestedStructures(): void
    {
        $ast = [
            'type' => 'SELECT',
            'where' => [
                [
                    'type' => 'operator',
                    'operator' => 'AND',
                    'children' => [
                        [
                            'type' => 'operator',
                            'operator' => '=',
                            'children' => [
                                ['type' => 'column', 'value' => 'active'],
                                ['type' => 'constant', 'value' => '1'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $normalized = $this->normalizer->normalize($ast);

        // Verify nested structure is preserved and normalized
        $this->assertIsArray($normalized['where']);
        $this->assertIsArray($normalized['where'][0]['children']);
        $this->assertEquals('=', $normalized['where'][0]['children'][0]['operator']);
    }
}
