<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use ShuttleBook\Infrastructure\DecimalMath;

/** Rincian sewa menyimpan jumlah dan waktu pengembalian sehingga dipisahkan dari rincian produk. */
final class SewaRaket
{
    public function __construct(
        private readonly int $id,
        private readonly int $transactionId,
        private readonly int $racketId,
        private readonly int $qty,
        private readonly string $hargaSatuan,
        private readonly string $subtotal,
        private readonly int $qtyDikembalikan,
        private readonly ?DateTimeImmutable $returnedAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getTransactionId(): int { return $this->transactionId; }
    public function getRacketId(): int { return $this->racketId; }
    public function getQty(): int { return $this->qty; }
    public function getHargaSatuan(): string { return $this->hargaSatuan; }
    public function getSubtotal(): string { return $this->subtotal; }
    public function getQtyDikembalikan(): int { return $this->qtyDikembalikan; }
    public function getReturnedAt(): ?DateTimeImmutable { return $this->returnedAt; }

    public function hitungSubtotal(): string
    {
        return DecimalMath::mulQty($this->hargaSatuan, $this->qty);
    }

    public function catatPengembalian(int $qty): self
    {
        if ($qty <= 0 || $this->qtyDikembalikan + $qty > $this->qty) {
            throw new InvalidArgumentException('Jumlah pengembalian raket tidak valid.');
        }
        return new self(
            $this->id,
            $this->transactionId,
            $this->racketId,
            $this->qty,
            $this->hargaSatuan,
            $this->subtotal,
            $this->qtyDikembalikan + $qty,
            new DateTimeImmutable('now')
        );
    }
}
