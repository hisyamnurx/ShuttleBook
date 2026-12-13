<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

/** Harga disimpan sebagai teks desimal. Layanan membuat salinan baru saat status berubah. */
final class Lapangan
{
    public function __construct(
        private readonly int $id,
        private readonly string $nama,
        private readonly ?string $deskripsi,
        private readonly string $hargaPerJam,
        private readonly StatusAktif $status
    ) {}

    public function getId(): int { return $this->id; }
    public function getNama(): string { return $this->nama; }
    public function getDeskripsi(): ?string { return $this->deskripsi; }
    public function getHargaPerJam(): string { return $this->hargaPerJam; }
    public function getStatus(): StatusAktif { return $this->status; }

    public function cekInfo(): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'deskripsi' => $this->deskripsi,
            'harga_per_jam' => $this->hargaPerJam,
            'status' => $this->status->value,
        ];
    }

    public function ubahStatus(StatusAktif $status): self
    {
        return new self($this->id, $this->nama, $this->deskripsi, $this->hargaPerJam, $status);
    }
}
