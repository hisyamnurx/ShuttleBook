<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** BookingService mengatur penguncian slot dan pemeriksaan jadwal yang bertumpang tindih. */
final class Jadwal
{
    public function __construct(
        private readonly int $id,
        private readonly int $courtId,
        private readonly DateTimeImmutable $tanggal,
        private readonly string $jamMulai,
        private readonly string $jamSelesai,
        private readonly StatusSlot $statusSlot
    ) {}

    public function getId(): int { return $this->id; }
    public function getCourtId(): int { return $this->courtId; }
    public function getTanggal(): DateTimeImmutable { return $this->tanggal; }
    public function getJamMulai(): string { return $this->jamMulai; }
    public function getJamSelesai(): string { return $this->jamSelesai; }
    public function getStatusSlot(): StatusSlot { return $this->statusSlot; }

    public function cekKetersediaan(): bool
    {
        return $this->statusSlot === StatusSlot::TERSEDIA;
    }

    public function ubahStatus(StatusSlot $status): self
    {
        return new self($this->id, $this->courtId, $this->tanggal, $this->jamMulai, $this->jamSelesai, $status);
    }
}
