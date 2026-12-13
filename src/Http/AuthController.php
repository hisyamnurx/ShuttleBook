<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\AuthService;
use ShuttleBook\Domain\Role;
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};

final class AuthController extends BaseController
{
    public function showLogin(int $cartCount = 0): void
    {
        $user = $this->auth->currentUser();
        if ($user) {
            View::redirect($user->getRole() === Role::ADMIN ? '/admin' : '/', 302);
            return;
        }
        $oldIdentitas = $_SESSION['old_identitas'] ?? '';
        $loginError = $_SESSION['login_error'] ?? '';
        unset($_SESSION['old_identitas'], $_SESSION['login_error']);

        $this->view->render('auth/login', array_merge(
            $this->sharedPublicData('Masuk | ShuttleBook', 'login', $cartCount),
            ['oldIdentitas' => $oldIdentitas, 'loginError' => $loginError]
        ), 'layouts/auth');
    }

    public function login(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }

        $identitas = is_string($post['identitas'] ?? null) ? trim($post['identitas']) : '';
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';

        if ($identitas === '' || $password === '' || strlen($identitas) > 100 || strlen($password) > 255) {
            $_SESSION['login_error'] = 'Isi username atau email dan kata sandi dengan benar.';
            $_SESSION['old_identitas'] = $identitas;
            View::redirect('/login');
            return;
        }

        if (time() - ($_SESSION['attempt_start'] ?? 0) > 60) {
            $_SESSION['attempt_start'] = time();
            $_SESSION['attempts'] = 0;
        }
        if (($_SESSION['attempts'] ?? 0) >= 5) {
            $_SESSION['login_error'] = 'Terlalu banyak percobaan login. Coba lagi setelah satu menit.';
            View::redirect('/login');
            return;
        }

        $user = $this->auth->login($identitas, $password);
        if (!$user) {
            $_SESSION['attempts'] = ($_SESSION['attempts'] ?? 0) + 1;
            $_SESSION['login_error'] = 'Username/email atau kata sandi salah, atau akun tidak aktif.';
            $_SESSION['old_identitas'] = $identitas;
            View::redirect('/login');
            return;
        }

        unset($_SESSION['attempts'], $_SESSION['attempt_start']);
        $this->session->flash('success', 'Selamat datang kembali, ' . $user->getNamaLengkap() . '.');
        View::redirect($user->getRole() === Role::ADMIN ? '/admin' : '/');
    }

    public function showRegister(int $cartCount = 0): void
    {
        if ($this->auth->currentUser()) {
            View::redirect('/', 302);
            return;
        }
        $old = $_SESSION['reg_old'] ?? [];
        $errors = $_SESSION['reg_errors'] ?? [];
        unset($_SESSION['reg_old'], $_SESSION['reg_errors']);

        $this->view->render('auth/register', array_merge(
            $this->sharedPublicData('Daftar Akun | ShuttleBook', 'register', $cartCount),
            ['old' => $old, 'errors' => $errors]
        ), 'layouts/auth');
    }

    public function register(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $res = $this->auth->register($post);
        if (!$res['ok']) {
            $_SESSION['reg_errors'] = $res['errors'] ?? [];
            $_SESSION['reg_old'] = [
                'nama_lengkap' => (string) ($post['nama_lengkap'] ?? ''),
                'email' => (string) ($post['email'] ?? ''),
                'no_telp' => (string) ($post['no_telp'] ?? ''),
                'username' => (string) ($post['username'] ?? ''),
            ];
            $this->session->flash('error', 'Periksa kembali kolom pendaftaran yang masih belum valid.');
            View::redirect('/register');
            return;
        }

        $this->session->flash('success', 'Pendaftaran berhasil! Silakan masuk menggunakan akun baru Anda.');
        $_SESSION['old_identitas'] = (string) ($post['username'] ?? '');
        View::redirect('/login');
    }

    public function logout(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $this->auth->logout();
        $this->session->flash('info', 'Anda telah keluar dari ShuttleBook.');
        View::redirect('/login');
    }

    public function showProfile(int $cartCount = 0): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $errors = $_SESSION['prof_errors'] ?? [];
        unset($_SESSION['prof_errors']);

        $this->view->render('auth/profile', array_merge(
            $this->sharedPublicData('Akun & Profil Saya | ShuttleBook', 'profil', $cartCount),
            ['user' => $user, 'errors' => $errors]
        ));
    }

    public function updateProfile(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $res = $this->auth->updateProfile($user, $post);
        if (!$res['ok']) {
            $_SESSION['prof_errors'] = $res['errors'] ?? [];
            $this->session->flash('error', 'Gagal memperbarui profil. Periksa input Anda.');
        } else {
            $this->session->flash('success', 'Data profil Anda berhasil diperbarui.');
        }
        View::redirect('/profil');
    }

    public function changePassword(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $res = $this->auth->changePassword(
            $user,
            (string) ($post['password_lama'] ?? ''),
            (string) ($post['password_baru'] ?? ''),
            (string) ($post['password_konfirmasi'] ?? '')
        );
        if (!$res['ok']) {
            $_SESSION['prof_errors'] = $res['errors'] ?? [];
            $this->session->flash('error', 'Gagal mengganti kata sandi. Periksa pesan kesalahan di form.');
        } else {
            $this->session->flash('success', 'Kata sandi Anda berhasil diperbarui.');
        }
        View::redirect('/profil');
    }
}
