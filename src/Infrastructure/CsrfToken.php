<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

/**
 * Membuat dan memeriksa token CSRF untuk setiap sesi.
 */
final class CsrfToken
{
    public function get(): string
    {
        if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public function valid(?string $token): bool
    {
        return $token !== null
            && isset($_SESSION['csrf'])
            && is_string($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
    }
}
