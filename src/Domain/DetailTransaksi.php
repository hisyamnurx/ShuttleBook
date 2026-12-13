<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use ShuttleBook\Infrastructure\DecimalMath;

/** Khusus produk. SQL menghitung subtotal secara otomatis dan aplikasi hanya membaca nilainya. */
final class DetailTransaksi
{
    public function __construct(
        private readonly int $id,
        private readonly int $transactionId,
        private readonly int $productId,
        private readonly string $namaItem,
        private readonly int $qty,
        private readonly string $hargaSatuan,
        private readonly string $subtotal
    ) {}

    public function getId(): int { return $this->id; }
    public function getTransactionId(): int { return $this->transactionId; }
    public function getProductId(): int { return $this->productId; }
    public function getNamaItem(): string { return $this->namaItem; }
    public function getQty(): int { return $this->qty; }
    public function getHargaSatuan(): string { return $this->hargaSatuan; }
    public function getSubtotal(): string { return $this->subtotal; }

    public function hitungSubtotal(): string
    {
        return DecimalMath::mulQty($this->hargaSatuan, $this->qty);
    }
}
