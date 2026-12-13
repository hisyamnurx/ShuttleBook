<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Pemilik dapat memberi satu penilaian dari 1 sampai 5 untuk setiap reservasi yang selesai. */
final class Rating
{
    public function __construct(
        private readonly int $id,
        private readonly int $reservationId,
        private readonly int $userId,
        private readonly int $courtId,
        private readonly int $nilai,
        private readonly ?string $ulasan,
        private readonly DateTimeImmutable $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getReservationId(): int { return $this->reservationId; }
    public function getUserId(): int { return $this->userId; }
    public function getCourtId(): int { return $this->courtId; }
    public function getNilai(): int { return $this->nilai; }
    public function getUlasan(): ?string { return $this->ulasan; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function validasiKelayakan(Reservasi $reservasi): bool
    {
        return $reservasi->getId() === $this->reservationId
            && $reservasi->getUserId() === $this->userId
            && $reservasi->getStatus() === StatusReservasi::SELESAI
            && $this->nilai >= 1
            && $this->nilai <= 5;
    }
}
