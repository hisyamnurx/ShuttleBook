<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Setiap mutasi mengacu pada satu produk atau raket. InventoriService mengatur perubahan stok dengan menambahkan catatan baru. */
final class PergerakanStok
{
    public function __construct(
        private readonly int $id,
        private readonly ?int $transactionId,
        private readonly JenisStok $itemType,
        private readonly ?int $productId,
        private readonly ?int $racketId,
        private readonly ArahStok $jenis,
        private readonly int $qty,
        private readonly string $catatan,
        private readonly int $createdBy,
        private readonly DateTimeImmutable $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getTransactionId(): ?int { return $this->transactionId; }
    public function getItemType(): JenisStok { return $this->itemType; }
    public function getProductId(): ?int { return $this->productId; }
    public function getRacketId(): ?int { return $this->racketId; }
    public function getJenis(): ArahStok { return $this->jenis; }
    public function getQty(): int { return $this->qty; }
    public function getCatatan(): string { return $this->catatan; }
    public function getCreatedBy(): int { return $this->createdBy; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function validasiReferensi(): bool
    {
        if ($this->qty <= 0) {
            return false;
        }
        return match ($this->itemType) {
            JenisStok::PRODUK => $this->productId !== null && $this->racketId === null,
            JenisStok::RAKET => $this->racketId !== null && $this->productId === null,
        };
    }
}
