<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum StatusTransaksi: string
{
    case DRAFT = 'Draft';
    case PENDING = 'Pending';
    case LUNAS = 'Lunas';
    case BATAL = 'Batal';
}
