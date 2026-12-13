<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Riwayat tidak dapat diubah dan menyimpan identitas pengguna yang melakukan perubahan. */
final class RiwayatReservasi
{
    public function __construct(
        private readonly int $id,
        private readonly int $reservationId,
        private readonly string $statusLama,
        private readonly string $statusBaru,
        private readonly string $catatan,
        private readonly int $changedBy,
        private readonly DateTimeImmutable $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getReservationId(): int { return $this->reservationId; }
    public function getStatusLama(): string { return $this->statusLama; }
    public function getStatusBaru(): string { return $this->statusBaru; }
    public function getCatatan(): string { return $this->catatan; }
    public function getChangedBy(): int { return $this->changedBy; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function ringkas(): string
    {
        return sprintf('%s -> %s (%s)', $this->statusLama, $this->statusBaru, $this->catatan);
    }
}
