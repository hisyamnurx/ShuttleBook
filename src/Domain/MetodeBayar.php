<?php
declare(strict_types=1);
namespace ShuttleBook\Domain;
enum MetodeBayar: string
{
    case CASH = 'Cash';
    case QRIS = 'QRIS';
    case EWALLET = 'E-Wallet';
    case TRANSFER = 'Transfer';
}
