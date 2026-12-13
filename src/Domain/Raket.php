<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

/** Stok raket berarti jumlah tersedia. Peminjaman, pengembalian, dan mutasi wajib atomik melalui InventoriService. */
final class Raket
{
    public function __construct(
        private readonly int $id,
        private readonly string $kode,
        private readonly string $nama,
        private readonly string $hargaSewa,
        private readonly int $stok,
        private readonly StatusAktif $status
    ) {}

    public function getId(): int { return $this->id; }
    public function getKode(): string { return $this->kode; }
    public function getNama(): string { return $this->nama; }
    public function getHargaSewa(): string { return $this->hargaSewa; }
    public function getStok(): int { return $this->stok; }
    public function getStatus(): StatusAktif { return $this->status; }

    public function cekStok(int $qty): bool
    {
        return $this->status === StatusAktif::AKTIF && $qty > 0 && $this->stok >= $qty;
    }
}
