<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use ShuttleBook\Infrastructure\Config;

$envFile = getenv('SHUTTLEBOOK_ENV_FILE') ?: (__DIR__ . '/.env');
if (is_file($envFile)) {
    Config::load($envFile);
}

date_default_timezone_set(Config::get('APP_TIMEZONE', 'Asia/Jakarta'));

if (!function_exists('ui_text')) {
    function ui_text(string $text): string
    {
        return preg_replace('/[\x{2010}-\x{2015}\x{2212}\x{2E3A}\x{2E3B}\x{FE58}\x{FE63}\x{FF0D}]/u', '-', $text) ?? $text;
    }
}

if (!function_exists('e')) {
    function e(?string $text): string
    {
        return htmlspecialchars(ui_text($text ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('rupiah')) {
    function rupiah(string|int|float $amount): string
    {
        $negative = false;
        $str = trim((string) $amount);
        if (str_starts_with($str, '-')) {
            $negative = true;
            $str = substr($str, 1);
        }
        $parts = explode('.', $str);
        $intPart = ltrim($parts[0] === '' ? '0' : $parts[0], '0');
        if ($intPart === '') {
            $intPart = '0';
        }
        $formatted = '';
        $len = strlen($intPart);
        for ($i = 0; $i < $len; $i++) {
            if ($i > 0 && ($len - $i) % 3 === 0) {
                $formatted .= '.';
            }
            $formatted .= $intPart[$i];
        }
        return ($negative ? '-' : '') . 'Rp' . $formatted;
    }
}

if (!function_exists('format_tanggal_id')) {
    function format_tanggal_id(string $dateStr, bool $short = false): string
    {
        $ts = strtotime($dateStr);
        if ($ts === false) {
            return $dateStr;
        }
        $daysFull = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $daysShort = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $monthsFull = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $monthsShort = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        $w = (int) date('w', $ts);
        $d = (int) date('j', $ts);
        $m = (int) date('n', $ts);
        $y = date('Y', $ts);

        if ($short) {
            return "{$daysShort[$w]}, {$d} {$monthsShort[$m]} {$y}";
        }
        return "{$daysFull[$w]}, {$d} {$monthsFull[$m]} {$y}";
    }
}

if (!function_exists('format_jam_slot')) {
    function format_jam_slot(string $start, string $end): string
    {
        $s = str_replace(':', '.', substr($start, 0, 5));
        $e = str_replace(':', '.', substr($end, 0, 5));
        return "{$s}-{$e} WIB";
    }
}
