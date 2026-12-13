<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
use DateTimeImmutable;

/** Kelas dasar akun. AuthService mengatur autentikasi melalui verifikasiPassword tanpa menyediakan akses publik ke hash kata sandi. */
abstract class Pengguna
{
    public function __construct(
        private readonly int $id,
        private readonly string $namaLengkap,
        private readonly string $email,
        private readonly string $noTelp,
        private readonly string $username,
        private readonly string $passwordHash,
        private readonly Role $role,
        private readonly StatusAktif $status,
        private readonly DateTimeImmutable $createdAt,
        private readonly DateTimeImmutable $updatedAt
    ) {}

    public function getId(): int
    {
        return $this->id;
    }

    public function getNamaLengkap(): string
    {
        return $this->namaLengkap;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getNoTelp(): string
    {
        return $this->noTelp;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getStatus(): StatusAktif
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function verifikasiPassword(string $password): bool
    {
        return password_verify($password, $this->passwordHash);
    }

    public function isAktif(): bool
    {
        return $this->status === StatusAktif::AKTIF;
    }

    abstract public function getBeranda(): string;
}
