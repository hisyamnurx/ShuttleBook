<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use ShuttleBook\Domain\Pengguna;

interface UserRepository
{
    public function findByIdentitas(string $identitas): ?Pengguna;
    public function findById(int $id): ?Pengguna;
    public function existsByEmail(string $email, ?int $excludeUserId = null): bool;
    public function existsByUsername(string $username, ?int $excludeUserId = null): bool;
    public function createPenyewa(string $namaLengkap, string $email, string $noTelp, string $username, string $passwordHash): int;
    public function updateProfile(int $userId, string $namaLengkap, string $email, string $noTelp): void;
    public function updatePassword(int $userId, string $passwordHash): void;
}
