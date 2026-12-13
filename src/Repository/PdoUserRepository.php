<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use DateTimeImmutable;
use PDO;
use ShuttleBook\Application\UserRepository;
use ShuttleBook\Domain\{Admin, Pengguna, Penyewa, Role, StatusAktif};

final class PdoUserRepository implements UserRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function findByIdentitas(string $identitas): ?Pengguna
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :u OR email = :e LIMIT 2');
        $stmt->execute(['u' => $identitas, 'e' => $identitas]);
        $rows = $stmt->fetchAll();
        return count($rows) === 1 ? $this->hydrate($rows[0]) : null;
    }

    public function findById(int $id): ?Pengguna
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    public function existsByEmail(string $email, ?int $excludeUserId = null): bool
    {
        if ($excludeUserId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email AND id <> :id LIMIT 1');
            $stmt->execute(['email' => $email, 'id' => $excludeUserId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function existsByUsername(string $username, ?int $excludeUserId = null): bool
    {
        if ($excludeUserId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE username = :username AND id <> :id LIMIT 1');
            $stmt->execute(['username' => $username, 'id' => $excludeUserId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE username = :username LIMIT 1');
            $stmt->execute(['username' => $username]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function createPenyewa(string $namaLengkap, string $email, string $noTelp, string $username, string $passwordHash): int
    {
        $now = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        // Pendaftaran selalu menetapkan peran Penyewa.
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (nama_lengkap, email, no_telp, username, password_hash, role, status, created_at, updated_at)
             VALUES (:nama, :email, :telp, :user, :hash, 'Penyewa', 'Aktif', :cr, :up)"
        );
        $stmt->execute([
            'nama' => $namaLengkap,
            'email' => $email,
            'telp' => $noTelp,
            'user' => $username,
            'hash' => $passwordHash,
            'cr' => $now,
            'up' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateProfile(int $userId, string $namaLengkap, string $email, string $noTelp): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET nama_lengkap = :nama, email = :email, no_telp = :telp, updated_at = :up WHERE id = :id'
        );
        $stmt->execute([
            'nama' => $namaLengkap,
            'email' => $email,
            'telp' => $noTelp,
            'up' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'id' => $userId,
        ]);
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash, updated_at = :up WHERE id = :id');
        $stmt->execute([
            'hash' => $passwordHash,
            'up' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'id' => $userId,
        ]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Pengguna
    {
        $role = Role::from((string) $row['role']);
        $class = $role === Role::ADMIN ? Admin::class : Penyewa::class;
        return new $class(
            (int) $row['id'],
            (string) $row['nama_lengkap'],
            (string) $row['email'],
            (string) $row['no_telp'],
            (string) $row['username'],
            (string) $row['password_hash'],
            $role,
            StatusAktif::from((string) $row['status']),
            new DateTimeImmutable((string) $row['created_at']),
            new DateTimeImmutable((string) $row['updated_at'])
        );
    }
}
