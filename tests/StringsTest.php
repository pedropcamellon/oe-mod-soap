<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\Support\Strings;
use PHPUnit\Framework\TestCase;

final class StringsTest extends TestCase
{
    public function testReturnsStringValue(): void
    {
        self::assertSame('POST', Strings::stringOrEmpty(['method' => 'POST'], 'method'));
    }

    public function testReturnsEmptyStringForNonStringValue(): void
    {
        self::assertSame('', Strings::stringOrEmpty(['method' => 42], 'method'));
    }

    public function testReturnsEmptyStringForMissingKey(): void
    {
        self::assertSame('', Strings::stringOrEmpty([], 'method'));
    }
}
