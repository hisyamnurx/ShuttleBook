<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Boleh memiliki banyak versi historis per transaksi, tetapi paling banyak satu versi aktif. Hanya diterbitkan setelah Lunas. */
final class Invoice
{
    public function __construct(
        private readonly int $id,
        private readonly int $transactionId,
        private readonly string $nomorInvoice,
        private readonly string $filePath,
        private readonly bool $isActive,
        private readonly DateTimeImmutable $generatedAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getTransactionId(): int { return $this->transactionId; }
    public function getNomorInvoice(): string { return $this->nomorInvoice; }
    public function getFilePath(): string { return $this->filePath; }
    public function getIsActive(): bool { return $this->isActive; }
    public function getGeneratedAt(): DateTimeImmutable { return $this->generatedAt; }

    public function generatePDF(): string
    {
        return $this->filePath;
    }
}
