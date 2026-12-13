<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use InvalidArgumentException;
use PDO;
use ShuttleBook\Domain\Pengguna;
use ShuttleBook\Infrastructure\{AuditLogger, SessionManager};

/**
 * Menangani pendaftaran, autentikasi, dan pengelolaan profil.
 */
final class AuthService
{
    // Gunakan hash bcrypt pembanding agar waktu verifikasi serupa ketika nama pengguna atau email tidak ditemukan.
    private const DUMMY_HASH = '$2y$10$8xt9XitPxrHa05uygdKBXuZAeBToA5cUJP9PCr51JsHEQjGS6gqPK';

    public function __construct(
        private readonly UserRepository $users,
        private readonly SessionManager $session,
        private readonly ?PDO $pdo = null
    ) {}

    public function login(string $identitas, string $password): ?Pengguna
    {
        $user = $this->users->findByIdentitas(trim($identitas));
        $verified = $user
            ? $user->verifikasiPassword($password)
            : password_verify($password, self::DUMMY_HASH);

        if (!$user || !$verified || !$user->isAktif()) {
            return null;
        }
        $this->session->login($user->getId());
        return $user;
    }

    public function currentUser(): ?Pengguna
    {
        $id = $this->session->userId();
        $user = $id === null ? null : $this->users->findById($id);
        if ($user && !$user->isAktif()) {
            $this->session->logout();
            return null;
        }
        return $user;
    }

    public function logout(): void
    {
        $this->session->logout();
    }

    /**
     * Pendaftaran hanya menghasilkan akun Penyewa.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, user_id?: int, errors?: array<string, string>}
     */
    public function register(array $input): array
    {
        $nama = trim((string) ($input['nama_lengkap'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $telp = trim((string) ($input['no_telp'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');

        $errors = [];
        if ($nama === '' || mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $errors['nama_lengkap'] = 'Nama lengkap wajib diisi (3-100 karakter).';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $errors['email'] = 'Masukkan alamat email yang valid.';
        } elseif ($this->users->existsByEmail($email)) {
            $errors['email'] = 'Email sudah terdaftar. Gunakan email lain.';
        }
        if ($telp === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $telp)) {
            $errors['no_telp'] = 'Nomor telepon wajib valid (8-20 digit/karakter telepon).';
        }
        if ($username === '' || !preg_match('/^[A-Za-z0-9_]{4,30}$/', $username)) {
            $errors['username'] = 'Username 4-30 karakter (huruf, angka, atau garis bawah).';
        } elseif ($this->users->existsByUsername($username)) {
            $errors['username'] = 'Username sudah digunakan.';
        }
        if (strlen($password) < 6 || strlen($password) > 255) {
            $errors['password'] = 'Kata sandi minimal 6 karakter.';
        }
        if ($confirm !== '' && $password !== $confirm) {
            $errors['password_confirm'] = 'Konfirmasi kata sandi tidak cocok.';
        } elseif (array_key_exists('password_confirm', $input) && $password !== $confirm) {
            $errors['password_confirm'] = 'Konfirmasi kata sandi tidak cocok.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $userId = $this->users->createPenyewa($nama, $email, $telp, $username, $hash);

        if ($this->pdo instanceof PDO) {
            (new AuditLogger($this->pdo))->log($userId, 'REGISTER_PENYEWA', 'users', $userId, ['username' => $username]);
        }
        return ['ok' => true, 'user_id' => $userId];
    }

    /**
     * Memperbarui profil pengguna yang sudah masuk.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function updateProfile(Pengguna $user, array $input): array
    {
        $nama = trim((string) ($input['nama_lengkap'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $telp = trim((string) ($input['no_telp'] ?? ''));

        $errors = [];
        if ($nama === '' || mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $errors['nama_lengkap'] = 'Nama lengkap wajib diisi (3-100 karakter).';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $errors['email'] = 'Format email tidak valid.';
        } elseif ($this->users->existsByEmail($email, $user->getId())) {
            $errors['email'] = 'Email sudah digunakan oleh akun lain.';
        }
        if ($telp === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $telp)) {
            $errors['no_telp'] = 'Nomor telepon wajib valid (8-20 karakter).';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->users->updateProfile($user->getId(), $nama, $email, $telp);
        if ($this->pdo instanceof PDO) {
            (new AuditLogger($this->pdo))->log($user->getId(), 'UPDATE_PROFIL', 'users', $user->getId(), ['email' => $email]);
        }
        return ['ok' => true];
    }

    /**
     * Mengganti kata sandi setelah memverifikasi kata sandi lama.
     *
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function changePassword(Pengguna $user, string $oldPassword, string $newPassword, string $confirmPassword): array
    {
        $errors = [];
        if ($oldPassword === '' || !$user->verifikasiPassword($oldPassword)) {
            $errors['password_lama'] = 'Kata sandi lama tidak sesuai.';
        }
        if (strlen($newPassword) < 6 || strlen($newPassword) > 255) {
            $errors['password_baru'] = 'Kata sandi baru minimal 6 karakter.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors['password_konfirmasi'] = 'Konfirmasi kata sandi baru tidak cocok.';
        }
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->users->updatePassword($user->getId(), password_hash($newPassword, PASSWORD_DEFAULT));
        if ($this->pdo instanceof PDO) {
            (new AuditLogger($this->pdo))->log($user->getId(), 'UBAH_PASSWORD', 'users', $user->getId(), []);
        }
        return ['ok' => true];
    }
}
