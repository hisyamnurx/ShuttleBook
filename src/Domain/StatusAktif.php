<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum StatusAktif: string
{
    case AKTIF = 'Aktif';
    case NONAKTIF = 'Nonaktif';
}
