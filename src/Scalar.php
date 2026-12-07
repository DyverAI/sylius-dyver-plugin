<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin;

final class Scalar
{
    public static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    public static function nullableString(mixed $value): ?string
    {
        return null === $value ? null : self::string($value);
    }

    public static function int(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    public static function nullableInt(mixed $value): ?int
    {
        return null === $value ? null : self::int($value);
    }

    /** @return list<string> */
    public static function strings(mixed $value): array
    {
        return \is_array($value) ? array_values(array_map(self::string(...), $value)) : [];
    }

    /** @return list<int> */
    public static function ints(mixed $value): array
    {
        return \is_array($value) ? array_values(array_map(self::int(...), $value)) : [];
    }
}
