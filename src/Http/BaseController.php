<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\AuthService;
use ShuttleBook\Domain\{Pengguna, Role};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};

abstract class BaseController
{
    public function __construct(
        protected readonly AuthService $auth,
        protected readonly SessionManager $session,
        protected readonly CsrfToken $csrf,
        protected readonly View $view
    ) {}

    protected function requireCsrf(array $post): bool
    {
        $token = is_string($post['csrf'] ?? null) ? $post['csrf'] : null;
        if (!$this->csrf->valid($token)) {
            http_response_code(419);
            echo 'Sesi formulir tidak valid (419). Silakan muat ulang halaman dan coba lagi.';
            return false;
        }
        return true;
    }

    protected function requireAuth(): ?Pengguna
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            $this->session->flash('warning', 'Silakan masuk ke akun Anda terlebih dahulu.');
            View::redirect('/login');
            return null;
        }
        return $user;
    }

    protected function requireAdmin(): ?Pengguna
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            $this->session->flash('warning', 'Silakan masuk menggunakan akun Admin.');
            View::redirect('/login');
            return null;
        }
        if ($user->getRole() !== Role::ADMIN) {
            http_response_code(403);
            $this->view->render('errors/403', [
                'pageTitle' => '403 | Akses Ditolak',
                'currentUser' => $user,
                'csrfToken' => $this->csrf->get(),
                'flashes' => $this->session->pullFlashes(),
            ], 'layouts/public');
            return null;
        }
        return $user;
    }

    /** @return array<string, mixed> */
    protected function sharedPublicData(string $title, string $activeNav = '', int $cartCount = 0): array
    {
        return [
            'pageTitle' => $title,
            'activeNav' => $activeNav,
            'currentUser' => $this->auth->currentUser(),
            'csrfToken' => $this->csrf->get(),
            'flashes' => $this->session->pullFlashes(),
            'cartCount' => $cartCount,
        ];
    }

    /** @return array<string, mixed> */
    protected function sharedAdminData(Pengguna $admin, string $title, string $activeNav = '', int $pendingCount = 0): array
    {
        return [
            'pageTitle' => $title,
            'activeNav' => $activeNav,
            'currentUser' => $admin,
            'csrfToken' => $this->csrf->get(),
            'flashes' => $this->session->pullFlashes(),
            'pendingCount' => $pendingCount,
        ];
    }
}
