<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

/**
 * Mengelola sesi dengan HttpOnly, SameSite=Lax, dan batas waktu tanpa aktivitas.
 */
final class SessionManager
{
    private const IDLE_SECONDS = 1800;

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('SHUTTLEBOOKSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > self::IDLE_SECONDS) {
            $this->logout();
        }
        $_SESSION['last_activity'] = time();
    }

    public function login(int $userId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $cart = $_SESSION['sb_cart'] ?? null;
        $_SESSION = [
            'user_id' => $userId,
            'last_activity' => time(),
        ];
        if (is_array($cart)) {
            $_SESSION['sb_cart'] = $cart;
        }
    }

    public function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function flash(string $type, string $message): void
    {
        $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type: string, message: string}> */
    public function pullFlashes(): array
    {
        $items = $_SESSION['flashes'] ?? [];
        unset($_SESSION['flashes']);
        return is_array($items) ? $items : [];
    }
}
