<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Satu reservasi memiliki satu slot. */
final class Reservasi
{
    public function __construct(
        private readonly int $id,
        private readonly string $kodeBooking,
        private readonly int $userId,
        private readonly int $scheduleId,
        private readonly StatusReservasi $status,
        private readonly string $totalLapangan,
        private readonly DateTimeImmutable $createdAt,
        private readonly DateTimeImmutable $expiresAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getKodeBooking(): string { return $this->kodeBooking; }
    public function getUserId(): int { return $this->userId; }
    public function getScheduleId(): int { return $this->scheduleId; }
    public function getStatus(): StatusReservasi { return $this->status; }
    public function getTotalLapangan(): string { return $this->totalLapangan; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getExpiresAt(): DateTimeImmutable { return $this->expiresAt; }

    public function reschedule(int $jadwalBaruId): self
    {
        return new self($this->id, $this->kodeBooking, $this->userId, $jadwalBaruId, $this->status, $this->totalLapangan, $this->createdAt, $this->expiresAt);
    }

    public function batalkan(string $alasan): self
    {
        return new self($this->id, $this->kodeBooking, $this->userId, $this->scheduleId, StatusReservasi::DIBATALKAN, $this->totalLapangan, $this->createdAt, $this->expiresAt);
    }

    public function konfirmasi(): self
    {
        return new self($this->id, $this->kodeBooking, $this->userId, $this->scheduleId, StatusReservasi::CONFIRMED, $this->totalLapangan, $this->createdAt, $this->expiresAt);
    }
}
