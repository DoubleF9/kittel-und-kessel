<?php
declare(strict_types=1);

namespace KK;

use DateTimeImmutable;
use DateTimeZone;

/** Aktuelle Zeit (Europe/Berlin). In Tests feststellbar. */
final class Clock
{
    private static ?DateTimeImmutable $fixed = null;

    public static function now(): DateTimeImmutable
    {
        return self::$fixed ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
    }

    public static function fix(?DateTimeImmutable $at): void
    {
        self::$fixed = $at;
    }

    public static function sql(DateTimeImmutable $t): string
    {
        return $t->format('Y-m-d H:i:s');
    }

    public static function parse(string $sql): DateTimeImmutable
    {
        return new DateTimeImmutable($sql, new DateTimeZone('Europe/Berlin'));
    }
}
