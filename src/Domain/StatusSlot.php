<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum StatusSlot: string
{
    case TERSEDIA = 'Tersedia';
    case DITAHAN = 'Ditahan';
    case TERPESAN = 'Terpesan';
    case MAINTENANCE = 'Maintenance';
}
