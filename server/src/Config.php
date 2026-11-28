<?php
declare(strict_types=1);

namespace KK;

/** Zugriff auf server/config.php, z. B. Config::get('mail.owner'). */
final class Config
{
    private static array $values = [];

    public static function load(array $values): void
    {
        self::$values = $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::$values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($v) || !array_key_exists($part, $v)) {
                return $default;
            }
            $v = $v[$part];
        }
        return $v;
    }

    /** Nur für Tests: einzelne Werte überschreiben. */
    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($ref)) {
                $ref = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }
}
