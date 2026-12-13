<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

/** Penjualan produk dicatat melalui DetailTransaksi. Atribut satuan dan stockmin mengikuti Tugas 5. */
final class Produk
{
    public function __construct(
        private readonly int $id,
        private readonly string $kode,
        private readonly string $nama,
        private readonly string $satuan,
        private readonly string $harga,
        private readonly int $stockmin,
        private readonly int $stok,
        private readonly StatusAktif $status
    ) {}

    public function getId(): int { return $this->id; }
    public function getKode(): string { return $this->kode; }
    public function getNama(): string { return $this->nama; }
    public function getSatuan(): string { return $this->satuan; }
    public function getHarga(): string { return $this->harga; }
    public function getStockmin(): int { return $this->stockmin; }
    public function getStok(): int { return $this->stok; }
    public function getStatus(): StatusAktif { return $this->status; }

    public function cekStok(int $qty): bool
    {
        return $this->status === StatusAktif::AKTIF && $qty > 0 && $this->stok >= $qty;
    }

    public function diBawahMinimum(): bool
    {
        return $this->stok <= $this->stockmin;
    }
}
