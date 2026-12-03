<?php

namespace KiriminAja\Base\Config\Cache;

/**
 * Request/process-local SDK configuration. Cache persistence is only a fallback.
 *
 * @internal
 */
final class RuntimeConfiguration
{
    private static array $values = [];

    public static function get(string $key): mixed
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }

        try {
            return Cache::getCache($key);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        self::$values[$key] = $value;
        try {
            Cache::setCache($key, $value);
        } catch (\Throwable $e) {
            // Explicit configuration remains authoritative when persistence fails.
        }
    }

    public static function clear(string $key): void
    {
        // A local null masks stale cache values if deletion is unavailable.
        self::$values[$key] = null;
        try {
            Cache::remove($key);
        } catch (\Throwable $e) {
            // The local clear still takes effect.
        }
    }

    public static function reset(): void
    {
        self::$values = [];
    }
}
