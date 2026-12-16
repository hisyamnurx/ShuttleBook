<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Domain\{Pengguna, Role};

/**
 * Menampilkan templat PHP dengan tata letak pilihan dan menyediakan respons JSON.
 */
final class View
{
    private string $viewsDir;

    public static function slotTimes(array $row): string
    {
        if (empty($row['slots'])) return format_jam_slot($row['jam_mulai'], $row['jam_selesai']);
        return implode(' · ', array_map(static fn(array $s): string =>
            $s['court_name'] . ' ' . format_jam_slot($s['jam_mulai'], $s['jam_selesai']), $row['slots']));
    }

    public function __construct(?string $viewsDir = null)
    {
        $this->viewsDir = $viewsDir ?? (dirname(__DIR__, 2) . '/views');
    }

    /**
     * Menampilkan templat dengan tata letak layouts/public, layouts/admin, atau tanpa tata letak
     * (null).
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/public'): void
    {
        $viewPath = $this->viewsDir . '/' . ltrim($template, '/') . '.php';
        if (!is_file($viewPath)) {
            http_response_code(500);
            echo 'Template tampilan tidak ditemukan.';
            return;
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $viewPath;
        $content = ob_get_clean() ?: '';

        if ($layout === null) {
            echo $content;
            return;
        }

        $layoutPath = $this->viewsDir . '/' . ltrim($layout, '/') . '.php';
        if (!is_file($layoutPath)) {
            echo $content;
            return;
        }
        require $layoutPath;
    }

    /** @param array<string, mixed> $payload */
    public static function json(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function redirect(string $url, int $code = 303): void
    {
        header('Location: ' . $url, true, $code);
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            'Tersedia', 'Confirmed', 'Selesai', 'Lunas', 'Paid', 'Aktif', 'Masuk', 'Applied' => 'sb-badge--success',
            'Ditahan', 'Menunggu Pembayaran', 'Pending', 'Draft' => 'sb-badge--warning',
            'Maintenance', 'Dibatalkan', 'Kedaluwarsa', 'Batal', 'Failed', 'Expired', 'Nonaktif', 'Keluar' => 'sb-badge--danger',
            default => 'sb-badge--neutral',
        };
    }

    public static function isAdmin(?Pengguna $user): bool
    {
        return $user !== null && $user->getRole() === Role::ADMIN;
    }
}
