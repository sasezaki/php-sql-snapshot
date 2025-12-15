<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Comparator;

class AstComparator
{
    /** @var array<int, string> */
    private array $differences = [];

    /**
     * Compare two AST structures.
     *
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $actual
     * @return bool True if ASTs are equal
     */
    public function compare(array $expected, array $actual): bool
    {
        $this->differences = [];
        $this->compareNodes($expected, $actual, 'root');

        return empty($this->differences);
    }

    /**
     * Get differences found during comparison.
     *
     * @return array<string>
     */
    public function getDifferences(): array
    {
        return $this->differences;
    }

    /**
     * Get formatted error message with differences.
     */
    public function getErrorMessage(): string
    {
        if (empty($this->differences)) {
            return 'ASTs are equal';
        }

        $message = "SQL AST comparison failed:\n\n";

        foreach ($this->differences as $i => $diff) {
            $message .= sprintf("%d. %s\n", $i + 1, $diff);
        }

        return $message;
    }

    /**
     * Compare two nodes recursively.
     */
    private function compareNodes(mixed $expected, mixed $actual, string $path): void
    {
        // Type mismatch
        if (gettype($expected) !== gettype($actual)) {
            $this->addDifference(
                $path,
                sprintf(
                    'Type mismatch: expected %s, got %s',
                    gettype($expected),
                    gettype($actual),
                ),
            );

            return;
        }

        // Both are arrays
        if (is_array($expected) && is_array($actual)) {
            $this->compareArrays($expected, $actual, $path);

            return;
        }

        // Both are scalar values
        if (!is_array($expected) && !is_array($actual)) {
            if ($expected !== $actual) {
                $this->addDifference(
                    $path,
                    sprintf(
                        'Value mismatch: expected "%s", got "%s"',
                        $this->formatValue($expected),
                        $this->formatValue($actual),
                    ),
                );
            }
        }
    }

    /**
     * Compare two arrays.
     *
     * @param array<mixed> $expected
     * @param array<mixed> $actual
     */
    private function compareArrays(array $expected, array $actual, string $path): void
    {
        // Check if both are associative or both are sequential
        $expectedIsAssoc = $this->isAssociativeArray($expected);
        $actualIsAssoc = $this->isAssociativeArray($actual);

        if ($expectedIsAssoc !== $actualIsAssoc) {
            $this->addDifference(
                $path,
                sprintf(
                    'Array type mismatch: expected %s array, got %s array',
                    $expectedIsAssoc ? 'associative' : 'sequential',
                    $actualIsAssoc ? 'associative' : 'sequential',
                ),
            );

            return;
        }

        // For associative arrays, compare keys and values
        if ($expectedIsAssoc) {
            $this->compareAssociativeArrays($expected, $actual, $path);
        } else {
            // For sequential arrays, compare by index
            $this->compareSequentialArrays($expected, $actual, $path);
        }
    }

    /**
     * Compare associative arrays.
     *
     * @param array<mixed> $expected
     * @param array<mixed> $actual
     */
    private function compareAssociativeArrays(array $expected, array $actual, string $path): void
    {
        $expectedKeys = array_keys($expected);
        $actualKeys = array_keys($actual);

        // Check for missing keys
        $missingKeys = array_diff($expectedKeys, $actualKeys);
        foreach ($missingKeys as $key) {
            $this->addDifference(
                "$path.$key",
                sprintf('Missing key: "%s"', $key),
            );
        }

        // Check for extra keys
        $extraKeys = array_diff($actualKeys, $expectedKeys);
        foreach ($extraKeys as $key) {
            $this->addDifference(
                "$path.$key",
                sprintf('Unexpected key: "%s"', $key),
            );
        }

        // Compare common keys
        $commonKeys = array_intersect($expectedKeys, $actualKeys);
        foreach ($commonKeys as $key) {
            $this->compareNodes($expected[$key], $actual[$key], "$path.$key");
        }
    }

    /**
     * Compare sequential arrays.
     *
     * @param array<mixed> $expected
     * @param array<mixed> $actual
     */
    private function compareSequentialArrays(array $expected, array $actual, string $path): void
    {
        $expectedCount = count($expected);
        $actualCount = count($actual);

        if ($expectedCount !== $actualCount) {
            $this->addDifference(
                $path,
                sprintf(
                    'Array length mismatch: expected %d elements, got %d elements',
                    $expectedCount,
                    $actualCount,
                ),
            );
        }

        // Compare elements up to the shorter length
        $minCount = min($expectedCount, $actualCount);
        for ($i = 0; $i < $minCount; $i++) {
            $this->compareNodes($expected[$i], $actual[$i], "$path[$i]");
        }
    }

    /**
     * Check if array is associative.
     *
     * @param array<mixed> $array
     */
    private function isAssociativeArray(array $array): bool
    {
        if (empty($array)) {
            return false;
        }

        return array_keys($array) !== range(0, count($array) - 1);
    }

    /**
     * Add a difference to the list.
     */
    private function addDifference(string $path, string $message): void
    {
        $this->differences[] = sprintf('[%s] %s', $path, $message);
    }

    /**
     * Format a value for display in error messages.
     */
    private function formatValue(mixed $value): string
    {
        if (is_null($value)) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value);

        return $encoded !== false ? $encoded : '';
    }
}
