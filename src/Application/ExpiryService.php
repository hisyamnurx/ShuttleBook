<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use PDO;
use ShuttleBook\Infrastructure\AuditLogger;
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository, TransactionRepository};

/**
 * Melepas slot reservasi Menunggu Pembayaran yang melewati tenggat. Proses ini dapat membuka
 * transaksi InnoDB sendiri atau mengikuti transaksi yang sedang berjalan.
 */
final class ExpiryService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ReservationRepository $reservations,
        private readonly CourtScheduleRepository $schedules,
        private readonly TransactionRepository $transactions
    ) {}

    public function releaseExpiredHolds(?int $onlyScheduleId = null): int
    {
        $ownTxn = !$this->pdo->inTransaction();
        if ($ownTxn) {
            $this->pdo->beginTransaction();
        }
        try {
            $expired = $this->reservations->findExpiredHolds($onlyScheduleId);
            $audit = new AuditLogger($this->pdo);
            $count = 0;

            foreach ($expired as $res) {
                $resId = (int) $res['id'];
                $schedId = (int) $res['schedule_id'];
                $userId = (int) $res['user_id'];

                $this->reservations->updateStatus($resId, 'Kedaluwarsa');
                $slot = $this->schedules->findScheduleWithCourt($schedId, true);
                if ($slot && $slot['status_slot'] === 'Ditahan') {
                    $this->schedules->updateStatusSlot($schedId, 'Tersedia');
                }
                $this->reservations->addHistory(
                    $resId,
                    'Menunggu Pembayaran',
                    'Kedaluwarsa',
                    'Masa penahanan slot berakhir sebelum pembayaran lunas.',
                    $userId
                );

                $activeTxn = $this->transactions->findActiveByReservationId($resId, true);
                if ($activeTxn && in_array($activeTxn['status'], ['Draft', 'Pending'], true)) {
                    $txnId = (int) $activeTxn['id'];
                    $this->transactions->updateStatus($txnId, 'Batal');
                    $this->transactions->expirePendingPaymentsForTransaction($txnId);
                }

                $audit->log($userId, 'HOLD_KEDALUWARSA', 'reservations', $resId, [
                    'kode_booking' => $res['kode_booking'],
                    'schedule_id' => $schedId,
                ]);
                $count++;
            }

            if ($ownTxn) {
                $this->pdo->commit();
            }
            return $count;
        } catch (\Throwable $e) {
            if ($ownTxn && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
