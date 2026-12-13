<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

use RuntimeException;

/**
 * Memuat konfigurasi dari .env. Nilai lingkungan yang sudah ditetapkan mendapat prioritas.
 */
final class Config
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $envPath): void
    {
        if (!is_file($envPath)) {
            throw new RuntimeException('Berkas konfigurasi lingkungan (.env) tidak ditemukan.');
        }
        $parsed = parse_ini_file($envPath, false, INI_SCANNER_RAW);
        if ($parsed === false) {
            throw new RuntimeException('Berkas konfigurasi lingkungan tidak dapat dibaca.');
        }
        foreach ($parsed as $k => $v) {
            self::$values[(string) $k] = trim((string) $v, " \t\n\r\0\x0B\"'");
        }
    }

    public static function get(string $key, ?string $default = null): string
    {
        $envOverride = getenv($key);
        if (is_string($envOverride) && $envOverride !== '') {
            return $envOverride;
        }
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        if ($default !== null) {
            return $default;
        }
        throw new RuntimeException("Konfigurasi wajib '{$key}' belum ditetapkan.");
    }

    public static function getInt(string $key, int $default): int
    {
        $val = self::get($key, (string) $default);
        return is_numeric($val) ? (int) $val : $default;
    }
}
