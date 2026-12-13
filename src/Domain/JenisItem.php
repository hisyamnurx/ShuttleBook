<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum JenisItem: string
{
    case LAPANGAN = 'Lapangan';
    case PRODUK = 'Produk';
    case RAKET = 'Raket';
}
