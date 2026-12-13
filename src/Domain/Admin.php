<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
use DateTimeImmutable;

/** Mewarisi profil Pengguna tanpa menggandakan atribut. Peran Admin menentukan akses ke halaman pengelolaan. */
final class Admin extends Pengguna
{
    public function getBeranda(): string
    {
        return '/admin';
    }

}
