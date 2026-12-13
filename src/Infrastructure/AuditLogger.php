<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

use DateTimeImmutable;
use PDO;

/**
 * Menyimpan aktivitas operasional dan tindakan Admin ke tabel audit_logs.
 */
final class AuditLogger
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param array<string, mixed> $detail
     */
    public function log(?int $userId, string $aksi, string $entity, int $entityId, array $detail = []): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (user_id, aksi, entity, entity_id, detail, created_at)
             VALUES (:uid, :aksi, :entity, :eid, :detail, :created_at)'
        );
        $stmt->execute([
            'uid' => $userId,
            'aksi' => $aksi,
            'entity' => $entity,
            'eid' => $entityId,
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
    }
}
