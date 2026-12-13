<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Atribut detail berisi larik asosiatif hasil penguraian JSON. Data audit tidak dapat diubah melalui metode publik. */
final class AuditLog
{
    public function __construct(
        private readonly int $id,
        private readonly ?int $userId,
        private readonly string $aksi,
        private readonly string $entity,
        private readonly int $entityId,
        private readonly array $detail,
        private readonly DateTimeImmutable $createdAt
    ) {}

    public function getId(): int { return $this->id; }
    public function getUserId(): ?int { return $this->userId; }
    public function getAksi(): string { return $this->aksi; }
    public function getEntity(): string { return $this->entity; }
    public function getEntityId(): int { return $this->entityId; }
    public function getDetail(): array { return $this->detail; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }

    public function ringkas(): string
    {
        return sprintf('[%s] %s pada %s #%d', $this->createdAt->format('Y-m-d H:i'), $this->aksi, $this->entity, $this->entityId);
    }
}
