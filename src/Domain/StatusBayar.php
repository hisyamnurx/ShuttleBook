<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum StatusBayar: string
{
    case PENDING = 'Pending';
    case PAID = 'Paid';
    case FAILED = 'Failed';
    case EXPIRED = 'Expired';
}
