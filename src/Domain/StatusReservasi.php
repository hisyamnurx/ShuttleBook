<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum StatusReservasi: string
{
    case MENUNGGU = 'Menunggu Pembayaran';
    case CONFIRMED = 'Confirmed';
    case SELESAI = 'Selesai';
    case DIBATALKAN = 'Dibatalkan';
    case KEDALUWARSA = 'Kedaluwarsa';
}
