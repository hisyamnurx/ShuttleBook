<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum Role: string
{
    case ADMIN = 'Admin';
    case PENYEWA = 'Penyewa';
}
