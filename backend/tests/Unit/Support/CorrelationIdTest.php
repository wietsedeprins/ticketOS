<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Correlation\CorrelationId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CorrelationIdTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function candidates(): iterable
    {
        yield 'uuid' => ['3f1c9a62-1b7e-4b8e-9d55-0a4f3c6b2e11', true];
        yield 'ulid' => ['01JEXAMPLE0000000000000000', true];
        yield 'null' => [null, false];
        yield 'empty' => ['', false];
        yield 'too short' => ['abc', false];
        yield 'too long' => [str_repeat('a', 65), false];
        yield 'newline injection' => ["abcdefgh\nlevel=critical", false];
        yield 'spaces' => ['abc def ghi', false];
        yield 'html' => ['<script>alert(1)</script>', false];
    }

    #[DataProvider('candidates')]
    public function test_validation(?string $value, bool $expected): void
    {
        $this->assertSame($expected, CorrelationId::isValid($value));
    }

    public function test_generated_ids_are_valid_and_unique(): void
    {
        $a = CorrelationId::generate();
        $b = CorrelationId::generate();

        $this->assertTrue(CorrelationId::isValid($a));
        $this->assertNotSame($a, $b);
    }
}
