<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use ShuttleBook\Infrastructure\DecimalMath;

/** Jenis item mencakup Lapangan, Produk, dan Raket. Harga dan stok wajib dibaca ulang saat checkout. */
final class ItemKeranjang
{
    public function __construct(
        private readonly string $kunci,
        private readonly JenisItem $jenis,
        private readonly int $referensiId,
        private readonly int $qty,
        private readonly string $hargaSatuan
    ) {}

    public function getKunci(): string { return $this->kunci; }
    public function getJenis(): JenisItem { return $this->jenis; }
    public function getReferensiId(): int { return $this->referensiId; }
    public function getQty(): int { return $this->qty; }
    public function getHargaSatuan(): string { return $this->hargaSatuan; }

    public function hitungSubtotal(): string
    {
        return DecimalMath::mulQty($this->hargaSatuan, $this->qty);
    }
}
