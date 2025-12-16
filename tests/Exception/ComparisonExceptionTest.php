<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Exception;

use PhpSqlSnapshot\Exception\ComparisonException;
use PHPUnit\Framework\TestCase;

class ComparisonExceptionTest extends TestCase
{
    public function testExceptionCanBeCreated(): void
    {
        $exception = new ComparisonException('Comparison failed');

        $this->assertInstanceOf(ComparisonException::class, $exception);
        $this->assertSame('Comparison failed', $exception->getMessage());
    }

    public function testExceptionCanBeThrown(): void
    {
        $this->expectException(ComparisonException::class);
        $this->expectExceptionMessage('Test comparison exception');

        throw new ComparisonException('Test comparison exception');
    }

    public function testExceptionWithCode(): void
    {
        $exception = new ComparisonException('Comparison failed', 456);

        $this->assertSame(456, $exception->getCode());
    }

    public function testExceptionWithPreviousException(): void
    {
        $previous = new \Exception('Previous exception');
        $exception = new ComparisonException('Comparison failed', 0, $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testExceptionIsRuntimeException(): void
    {
        $exception = new ComparisonException('Comparison failed');

        $this->assertInstanceOf(\RuntimeException::class, $exception);
    }
}
