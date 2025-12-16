<?php

declare(strict_types=1);

namespace PhpSqlSnapshot\Tests\Exception;

use PhpSqlSnapshot\Exception\ParseException;
use PHPUnit\Framework\TestCase;

class ParseExceptionTest extends TestCase
{
    public function testExceptionCanBeCreated(): void
    {
        $exception = new ParseException('Parse error occurred');

        $this->assertInstanceOf(ParseException::class, $exception);
        $this->assertSame('Parse error occurred', $exception->getMessage());
    }

    public function testExceptionCanBeThrown(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Test parse exception');

        throw new ParseException('Test parse exception');
    }

    public function testExceptionWithCode(): void
    {
        $exception = new ParseException('Parse error', 123);

        $this->assertSame(123, $exception->getCode());
    }

    public function testExceptionWithPreviousException(): void
    {
        $previous = new \Exception('Previous exception');
        $exception = new ParseException('Parse error', 0, $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testExceptionIsRuntimeException(): void
    {
        $exception = new ParseException('Parse error');

        $this->assertInstanceOf(\RuntimeException::class, $exception);
    }
}
