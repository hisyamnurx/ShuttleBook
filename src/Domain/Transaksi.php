<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Transaksi POS dapat tidak terkait reservasi. Total = biaya lapangan + detail produk + sewa raket. */
final class Transaksi
{
    public function __construct(
        private readonly int $id,
        private readonly string $nomorTransaksi,
        private readonly int $userId,
        private readonly ?int $reservationId,
        private readonly string $subtotal,
        private readonly string $grandTotal,
        private readonly StatusTransaksi $status,
        private readonly DateTimeImmutable $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getNomorTransaksi(): string { return $this->nomorTransaksi; }
    public function getUserId(): int { return $this->userId; }
    public function getReservationId(): ?int { return $this->reservationId; }
    public function getSubtotal(): string { return $this->subtotal; }
    public function getGrandTotal(): string { return $this->grandTotal; }
    public function getStatus(): StatusTransaksi { return $this->status; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function hitungTotal(): string
    {
        return $this->grandTotal;
    }

    public function finalisasi(): self
    {
        return new self($this->id, $this->nomorTransaksi, $this->userId, $this->reservationId, $this->subtotal, $this->grandTotal, StatusTransaksi::LUNAS, $this->createdAt);
    }
}
