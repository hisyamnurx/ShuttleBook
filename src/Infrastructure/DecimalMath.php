<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

use InvalidArgumentException;

/**
 * Menghitung nominal dua angka desimal menggunakan bilangan bulat dalam satuan sen. Cara ini
 * menghindari galat pembulatan dan menjaga batas DECIMAL(12,2).
 */
final class DecimalMath
{
    // Batas DECIMAL(12,2) adalah 9.999.999.999,99 atau 999999999999 sen.
    public const MAX_CENTS = 999999999999;

    /**
     * Membaca nominal seperti 85000, 85000.00, atau 85.000 dengan maksimal dua angka desimal. Isian
     * kosong, teks, tanda baca ganda seperti 85.000,,50, dan nilai di luar batas ditolak.
     */
    public static function parseStrictMoney(string $raw, bool $allowZero = true, bool $allowNegative = false): string
    {
        $trimmed = trim($raw);
        // Hapus awalan Rp dan spasi dari nominal yang sudah diformat.
        $trimmed = preg_replace('/^Rp\s*/i', '', $trimmed) ?? '';
        $trimmed = trim($trimmed);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Nominal uang wajib diisi.');
        }

        // Tolak tanda baca berulang, huruf, dan spasi di antara angka.
        if (!preg_match('/^-?[0-9.,]+$/', $trimmed)) {
            throw new InvalidArgumentException('Format nominal tidak valid. Masukkan angka yang benar.');
        }
        if (str_contains($trimmed, ',,') || str_contains($trimmed, '..') || str_contains($trimmed, '.,') || str_contains($trimmed, ',.')) {
            throw new InvalidArgumentException('Format nominal tidak valid. Periksa pemisah angka.');
        }

        $negative = false;
        if (str_starts_with($trimmed, '-')) {
            $negative = true;
            $trimmed = substr($trimmed, 1);
            if ($trimmed === '') {
                throw new InvalidArgumentException('Format nominal tidak valid.');
            }
        }
        if ($negative && !$allowNegative) {
            throw new InvalidArgumentException('Nominal tidak boleh bernilai negatif.');
        }

        $normalized = self::normalizeSeparators($trimmed);
        $cents = self::toCents($normalized);
        if ($negative) {
            $cents = -$cents;
        }

        if (!$allowZero && $cents === 0) {
            throw new InvalidArgumentException('Nominal harus lebih dari 0.');
        }
        if (abs($cents) > self::MAX_CENTS) {
            throw new InvalidArgumentException('Nominal melebihi batas maksimum kapasitas pembayaran (maks. Rp9.999.999.999).');
        }

        return self::fromCents($cents);
    }

    private static function normalizeSeparators(string $num): string
    {
        $hasDot = str_contains($num, '.');
        $hasComma = str_contains($num, ',');

        if ($hasDot && $hasComma) {
            // Format Indonesia menggunakan titik untuk ribuan dan koma untuk desimal, misalnya 1.250.000,50.
            $lastComma = strrpos($num, ',');
            $lastDot = strrpos($num, '.');
            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                $parts = explode(',', $num);
                if (count($parts) !== 2) {
                    throw new InvalidArgumentException('Format nominal desimal tidak valid.');
                }
                $intPart = str_replace('.', '', $parts[0]);
                return self::validateParts($intPart, $parts[1]);
            }
            throw new InvalidArgumentException('Format pemisah angka tidak konsisten.');
        }

        if ($hasComma) {
            $parts = explode(',', $num);
            if (count($parts) !== 2) {
                throw new InvalidArgumentException('Format koma desimal tidak valid.');
            }
            return self::validateParts($parts[0], $parts[1]);
        }

        if ($hasDot) {
            $parts = explode('.', $num);
            if (count($parts) === 2 && strlen($parts[1]) <= 2 && strlen($parts[0]) >= 1) {
                // Titik juga dapat menjadi pemisah desimal, misalnya 85000.50.
                return self::validateParts($parts[0], $parts[1]);
            }
            // Periksa pengelompokan ribuan seperti 85.000 atau 1.000.000.
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $num)) {
                return self::validateParts(str_replace('.', '', $num), '00');
            }
            throw new InvalidArgumentException('Format angka dengan titik tidak valid.');
        }

        return self::validateParts($num, '00');
    }

    private static function validateParts(string $intPart, string $decPart): string
    {
        if ($intPart === '' || !ctype_digit($intPart)) {
            throw new InvalidArgumentException('Format nominal tidak valid.');
        }
        if ($decPart === '' || !ctype_digit($decPart) || strlen($decPart) > 2) {
            throw new InvalidArgumentException('Bagian desimal maksimal 2 angka.');
        }
        $decPart = str_pad($decPart, 2, '0', STR_PAD_RIGHT);
        $intClean = ltrim($intPart, '0');
        if ($intClean === '') {
            $intClean = '0';
        }
        return "{$intClean}.{$decPart}";
    }

    public static function toCents(string $decimal): int
    {
        $str = trim($decimal);
        $negative = false;
        if (str_starts_with($str, '-')) {
            $negative = true;
            $str = substr($str, 1);
        }
        $parts = explode('.', $str);
        $whole = $parts[0] === '' ? '0' : $parts[0];
        $frac = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0', STR_PAD_RIGHT) : '00';
        if (!ctype_digit($whole) || !ctype_digit($frac)) {
            throw new InvalidArgumentException("Nilai desimal tidak valid: {$decimal}");
        }
        if (strlen($whole) > 13) {
            throw new InvalidArgumentException('Nominal melebihi batas maksimum kapasitas pembayaran.');
        }
        $cents = ((int) $whole * 100) + (int) $frac;
        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;
        return ($negative ? '-' : '') . $whole . '.' . str_pad((string) $frac, 2, '0', STR_PAD_LEFT);
    }

    public static function add(string $a, string $b): string
    {
        return self::fromCents(self::toCents($a) + self::toCents($b));
    }

    public static function sub(string $a, string $b): string
    {
        return self::fromCents(self::toCents($a) - self::toCents($b));
    }

    public static function mulQty(string $unitPrice, int $qty): string
    {
        return self::fromCents(self::toCents($unitPrice) * $qty);
    }

    public static function cmp(string $a, string $b): int
    {
        return self::toCents($a) <=> self::toCents($b);
    }

    public static function computeSlotPrice(string $hourlyRate, string $jamMulai, string $jamSelesai): string
    {
        $startSec = self::timeToSeconds($jamMulai);
        $endSec = self::timeToSeconds($jamSelesai);
        $minutes = max(0, intdiv($endSec - $startSec, 60));
        $centsPerHour = self::toCents($hourlyRate);
        $totalCents = (int) round(($centsPerHour * $minutes) / 60);
        return self::fromCents($totalCents);
    }

    private static function timeToSeconds(string $time): int
    {
        $parts = array_map('intval', explode(':', $time));
        return ($parts[0] ?? 0) * 3600 + ($parts[1] ?? 0) * 60 + ($parts[2] ?? 0);
    }
}
