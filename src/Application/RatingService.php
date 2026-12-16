<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use ShuttleBook\Infrastructure\AuditLogger;
use ShuttleBook\Repository\ReservationRepository;

/**
 * Membatasi penilaian dan ulasan lapangan pada reservasi yang sudah selesai.
 */
final class RatingService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ReservationRepository $reservations
    ) {}

    public function submitRating(int $reservationId, int $userId, mixed $rawNilai, string $ulasan): int
    {
        $nilai = filter_var($rawNilai, FILTER_VALIDATE_INT);
        if ($nilai === false || $nilai < 1 || $nilai > 5) {
            throw new InvalidArgumentException('Nilai rating wajib berupa bilangan bulat antara 1 sampai 5.');
        }

        $cleanUlasan = trim($ulasan);
        if (mb_strlen($cleanUlasan) > 1000) {
            throw new InvalidArgumentException('Ulasan maksimal 1000 karakter.');
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $res = $this->reservations->findDetailedById($reservationId, true);
            if (!$res) {
                throw new RuntimeException('Data reservasi tidak ditemukan.');
            }
            if ((int) $res['user_id'] !== $userId) {
                throw new RuntimeException('Hanya pemilik reservasi yang dapat memberikan rating.');
            }
            if ($res['status'] !== 'Selesai' || !ReservationRepository::hasEnded($res)) {
                throw new InvalidArgumentException('Rating hanya dapat diberikan setelah reservasi berstatus Selesai.');
            }
            if (!empty($res['rating_id'])) {
                throw new RuntimeException('Reservasi ini sudah pernah diberi rating.');
            }

            $ratingId = $this->reservations->insertRating($reservationId, $userId, (int) $res['court_id'], $nilai, $cleanUlasan);
            $audit->log($userId, 'BERI_RATING', 'ratings', $ratingId, [
                'reservation_id' => $reservationId,
                'court_id' => $res['court_id'],
                'nilai' => $nilai,
            ]);

            $this->pdo->commit();
            return $ratingId;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Reservasi ini sudah pernah diberi rating.', 0, $e);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
