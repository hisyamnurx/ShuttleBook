<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
use DateTimeImmutable;

/** Mewarisi profil Pengguna. ID pengguna menentukan pemilik reservasi, transaksi, dan penilaian. */
final class Penyewa extends Pengguna
{
    public function getBeranda(): string
    {
        return '/penyewa';
    }

}
