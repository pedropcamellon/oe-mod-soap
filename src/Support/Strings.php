<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Support;

final class Strings
{
    /** @param array<string, mixed> $values */
    public static function stringOrEmpty(array $values, string $key): string
    {
        return is_string($values[$key] ?? null) ? $values[$key] : '';
    }
}
