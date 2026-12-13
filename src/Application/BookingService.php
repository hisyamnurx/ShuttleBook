<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use ShuttleBook\Infrastructure\{AuditLogger, Config, DecimalMath};
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository, TransactionRepository};

/**
 * Menangani pemesanan, pencegahan reservasi ganda, perubahan jadwal, dan pembatalan.
 */
final class BookingService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CourtScheduleRepository $schedules,
        private readonly ReservationRepository $reservations,
        private readonly TransactionRepository $transactions,
        private readonly ExpiryService $expiryService
    ) {}

    /**
     * Memeriksa masukan pemesanan sesuai ketentuan Tugas 9.
     */
    public function validateSelection(?string $tanggal, ?int $courtId, ?int $scheduleId): void
    {
        if ($tanggal === null || trim($tanggal) === '') {
            throw new InvalidArgumentException('Pilih tanggal bermain terlebih dahulu sebelum menampilkan atau memesan jadwal.');
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', trim($tanggal));
        if (!$dt || $dt->format('Y-m-d') !== trim($tanggal)) {
            throw new InvalidArgumentException('Format tanggal booking tidak valid.');
        }
        if (trim($tanggal) < date('Y-m-d')) {
            throw new InvalidArgumentException('Tanggal booking tidak boleh tanggal yang sudah lampau.');
        }
        if ($courtId === null || $courtId <= 0) {
            throw new InvalidArgumentException('Pilih lapangan terlebih dahulu sebelum melanjutkan booking.');
        }
        if ($scheduleId === null || $scheduleId <= 0) {
            throw new InvalidArgumentException('Pilih salah satu slot jadwal yang tersedia sebelum booking.');
        }
    }

    /**
     * Memesan slot dalam satu transaksi dengan penguncian baris InnoDB dan batasan unik.
     *
     * @return array<string, mixed>
     */
    public function buatReservasi(int $userId, int $scheduleId): array
    {
        if ($scheduleId <= 0) {
            throw new InvalidArgumentException('Pilih salah satu slot jadwal yang tersedia sebelum booking.');
        }

        $holdMinutes = max(5, Config::getInt('HOLD_MINUTES', 15));
        $audit = new AuditLogger($this->pdo);

        $this->pdo->beginTransaction();
        try {
            // Lepaskan penahanan yang kedaluwarsa pada slot ini dalam transaksi yang sama.
            $this->expiryService->releaseExpiredHolds($scheduleId);

            // Kunci baris jadwal tujuan.
            $slot = $this->schedules->findScheduleWithCourt($scheduleId, true);
            if (!$slot) {
                throw new RuntimeException('Slot jadwal tidak ditemukan pada sistem.');
            }
            if ($slot['court_status'] !== 'Aktif') {
                throw new RuntimeException('Lapangan sedang tidak aktif untuk pemesanan.');
            }

            $slotEndTs = strtotime($slot['tanggal'] . ' ' . $slot['jam_selesai']);
            if ($slot['tanggal'] < date('Y-m-d') || ($slot['tanggal'] === date('Y-m-d') && $slotEndTs !== false && $slotEndTs <= time())) {
                throw new InvalidArgumentException('Slot pada tanggal atau jam yang sudah lewat tidak dapat dipesan.');
            }

            if ($slot['status_slot'] === 'Maintenance') {
                throw new RuntimeException('Slot sedang dalam status Maintenance. Silakan pilih slot lain.');
            }
            if ($slot['status_slot'] !== 'Tersedia' || $this->reservations->hasActiveForSchedule($scheduleId)) {
                throw new RuntimeException('Slot sudah dipesan');
            }

            $totalLapangan = DecimalMath::computeSlotPrice(
                (string) $slot['harga_per_jam'],
                (string) $slot['jam_mulai'],
                (string) $slot['jam_selesai']
            );
            $createdAt = new DateTimeImmutable('now');
            $expiresAt = $createdAt->modify("+{$holdMinutes} minutes");
            $kodeBooking = 'SB-' . $createdAt->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $resId = $this->reservations->insertReservation(
                $kodeBooking,
                $userId,
                $scheduleId,
                $totalLapangan,
                $createdAt->format('Y-m-d H:i:s'),
                $expiresAt->format('Y-m-d H:i:s')
            );
            $this->schedules->updateStatusSlot($scheduleId, 'Ditahan');
            $this->reservations->addHistory(
                $resId,
                'Baru',
                'Menunggu Pembayaran',
                "Booking dibuat untuk {$slot['court_name']} ({$slot['tanggal']} " . substr((string) $slot['jam_mulai'], 0, 5) . '-' . substr((string) $slot['jam_selesai'], 0, 5) . ').',
                $userId
            );
            $audit->log($userId, 'BUAT_RESERVASI', 'reservations', $resId, [
                'kode_booking' => $kodeBooking,
                'schedule_id' => $scheduleId,
                'total_lapangan' => $totalLapangan,
            ]);

            $this->pdo->commit();

            return [
                'id' => $resId,
                'kode_booking' => $kodeBooking,
                'schedule_id' => $scheduleId,
                'court_name' => $slot['court_name'],
                'tanggal' => $slot['tanggal'],
                'jam_mulai' => $slot['jam_mulai'],
                'jam_selesai' => $slot['jam_selesai'],
                'total_lapangan' => $totalLapangan,
                'status' => 'Menunggu Pembayaran',
                'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Slot sudah dipesan', 0, $e);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Memindahkan reservasi dalam satu transaksi. Jika proses gagal, jadwal awal tetap berlaku.
     *
     * @return array<string, mixed>
     */
    public function reschedule(int $reservasiId, int $jadwalBaruId, int $aktorId, bool $isAdmin = false, string $alasan = '', string $selisihSimulasi = ''): array
    {
        if ($jadwalBaruId <= 0) {
            throw new InvalidArgumentException('Pilih slot pengganti terlebih dahulu.');
        }

        $minHours = max(0, Config::getInt('RESCHEDULE_MIN_HOURS', 2));
        $audit = new AuditLogger($this->pdo);

        $this->expiryService->releaseExpiredHolds();
        $this->pdo->beginTransaction();
        try {

            $res = $this->reservations->findDetailedById($reservasiId, true);
            if (!$res) {
                throw new RuntimeException('Data reservasi tidak ditemukan.');
            }
            if (!$isAdmin && (int) $res['user_id'] !== $aktorId) {
                throw new RuntimeException('Anda tidak memiliki izin mengubah reservasi ini.');
            }
            if (!in_array($res['status'], ['Menunggu Pembayaran', 'Confirmed'], true)) {
                throw new RuntimeException('Reschedule hanya diizinkan untuk reservasi berstatus Menunggu Pembayaran atau Confirmed.');
            }

            $oldScheduleId = (int) $res['schedule_id'];
            if ($oldScheduleId === $jadwalBaruId) {
                throw new InvalidArgumentException('Slot pengganti tidak boleh sama dengan slot saat ini.');
            }

            // Terapkan batas waktu perubahan jadwal bagi Penyewa.
            $oldStartTs = strtotime($res['tanggal'] . ' ' . $res['jam_mulai']);
            if (!$isAdmin && $oldStartTs !== false && ($oldStartTs - time()) < ($minHours * 3600)) {
                throw new RuntimeException("Batas waktu reschedule terlewati (minimal {$minHours} jam sebelum jam main).");
            }

            // Kunci kedua jadwal dari ID terkecil agar transaksi tidak saling menunggu.
            $firstId = min($oldScheduleId, $jadwalBaruId);
            $secondId = max($oldScheduleId, $jadwalBaruId);
            $firstSlot = $this->schedules->findScheduleWithCourt($firstId, true);
            $secondSlot = $this->schedules->findScheduleWithCourt($secondId, true);

            $oldSlot = $oldScheduleId === $firstId ? $firstSlot : $secondSlot;
            $newSlot = $jadwalBaruId === $firstId ? $firstSlot : $secondSlot;

            if (!$oldSlot || !$newSlot) {
                throw new RuntimeException('Jadwal lama atau jadwal pengganti tidak ditemukan.');
            }
            if ($newSlot['court_status'] !== 'Aktif') {
                throw new RuntimeException('Lapangan tujuan sedang nonaktif.');
            }
            $newEndTs = strtotime($newSlot['tanggal'] . ' ' . $newSlot['jam_selesai']);
            if ($newSlot['tanggal'] < date('Y-m-d') || ($newSlot['tanggal'] === date('Y-m-d') && $newEndTs !== false && $newEndTs <= time())) {
                throw new InvalidArgumentException('Slot pengganti sudah lewat.');
            }
            if ($newSlot['status_slot'] !== 'Tersedia' || $this->reservations->hasActiveForSchedule($jadwalBaruId)) {
                throw new RuntimeException('Slot pengganti sudah tidak tersedia.');
            }

            $oldPrice = (string) $res['total_lapangan'];
            $newPrice = DecimalMath::computeSlotPrice(
                (string) $newSlot['harga_per_jam'],
                (string) $newSlot['jam_mulai'],
                (string) $newSlot['jam_selesai']
            );
            $diff = DecimalMath::sub($newPrice, $oldPrice);
            $activeTxn = $this->transactions->findActiveByReservationId($reservasiId, true);
            if ($res['status'] === 'Menunggu Pembayaran' && $res['expires_at'] <= date('Y-m-d H:i:s')) {
                throw new RuntimeException('Masa penahanan reservasi sudah berakhir.');
            }
            if (($activeTxn['status'] ?? null) === 'Lunas' && DecimalMath::cmp($diff, '0.00') > 0) {
                if ($selisihSimulasi === '' || DecimalMath::cmp(DecimalMath::parseStrictMoney($selisihSimulasi, false, false), $diff) !== 0) {
                    throw new InvalidArgumentException('Konfirmasi pelunasan simulasi sebesar ' . rupiah($diff) . ' untuk memindahkan reservasi Lunas.');
                }
            }
            if (($activeTxn['status'] ?? null) === 'Lunas' && $activeTxn['booking_snapshot'] === null) {
                $this->transactions->preserveBookingSnapshot((int) $activeTxn['id'], [
                    'name' => $oldSlot['court_name'],
                    'date' => $oldSlot['tanggal'],
                    'start' => $oldSlot['jam_mulai'],
                    'end' => $oldSlot['jam_selesai'],
                    'amount' => $this->transactions->bookingCharge($activeTxn),
                ]);
            }

            // Lepaskan slot lama dan alokasikan slot baru.
            $this->schedules->updateStatusSlot($oldScheduleId, 'Tersedia');
            $newSlotStatus = $res['status'] === 'Confirmed' ? 'Terpesan' : 'Ditahan';
            $this->schedules->updateStatusSlot($jadwalBaruId, $newSlotStatus);
            $this->reservations->updateScheduleAndTotal($reservasiId, $jadwalBaruId, $newPrice);

            $oldLabel = "{$oldSlot['court_name']} ({$oldSlot['tanggal']} " . substr((string) $oldSlot['jam_mulai'], 0, 5) . '-' . substr((string) $oldSlot['jam_selesai'], 0, 5) . ')';
            $newLabel = "{$newSlot['court_name']} ({$newSlot['tanggal']} " . substr((string) $newSlot['jam_mulai'], 0, 5) . '-' . substr((string) $newSlot['jam_selesai'], 0, 5) . ')';
            $note = "Reschedule dari {$oldLabel} ke {$newLabel}. Selisih harga: " . rupiah($diff) . '.';
            if (trim($alasan) !== '') {
                $note .= ' Alasan: ' . trim($alasan);
            }

            $this->reservations->addHistory($reservasiId, (string) $res['status'], 'Rescheduled', $note, $aktorId);

            // Sesuaikan transaksi aktif jika ada.
            if ($activeTxn) {
                $txnId = (int) $activeTxn['id'];
                if (in_array($activeTxn['status'], ['Draft', 'Pending'], true)) {
                    $newGrandTotal = DecimalMath::add((string) $activeTxn['grand_total'], $diff);
                    $this->transactions->updateBookingCharge($txnId, $newGrandTotal, [
                        'name' => $newSlot['court_name'],
                        'date' => $newSlot['tanggal'],
                        'start' => $newSlot['jam_mulai'],
                        'end' => $newSlot['jam_selesai'],
                        'amount' => $newPrice,
                    ]);
                    $this->transactions->expirePendingPaymentsForTransaction($txnId);
                } elseif ($activeTxn['status'] === 'Lunas' && DecimalMath::cmp($diff, '0.00') !== 0) {
                    $this->reservations->insertAdjustment(
                        $reservasiId,
                        $jadwalBaruId,
                        'Reschedule',
                        $diff,
                        DecimalMath::cmp($diff, '0.00') > 0 ? 'Applied' : 'Pending',
                        $note,
                        $aktorId,
                        null,
                        (string) $activeTxn['nomor_transaksi']
                    );
                }
            }

            $audit->log($aktorId, 'RESCHEDULE_RESERVASI', 'reservations', $reservasiId, [
                'kode_booking' => $res['kode_booking'],
                'old_schedule_id' => $oldScheduleId,
                'new_schedule_id' => $jadwalBaruId,
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'diff' => $diff,
            ]);

            $this->pdo->commit();

            return [
                'reservation_id' => $reservasiId,
                'old_slot' => $oldLabel,
                'new_slot' => $newLabel,
                'diff' => $diff,
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Slot pengganti sudah dipesan pengguna lain.', 0, $e);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Membatalkan reservasi aktif dan melepas slot tanpa menghapus riwayat transaksi.
     */
    public function batalkan(int $reservasiId, int $aktorId, string $alasan = '', bool $isAdmin = false): void
    {
        $minHours = max(0, Config::getInt('CANCEL_MIN_HOURS', 2));
        $audit = new AuditLogger($this->pdo);

        $this->pdo->beginTransaction();
        try {
            $res = $this->reservations->findDetailedById($reservasiId, true);
            if (!$res) {
                throw new RuntimeException('Data reservasi tidak ditemukan.');
            }
            if (!$isAdmin && (int) $res['user_id'] !== $aktorId) {
                throw new RuntimeException('Anda tidak memiliki izin membatalkan reservasi ini.');
            }
            if (!in_array($res['status'], ['Menunggu Pembayaran', 'Confirmed'], true)) {
                throw new RuntimeException('Reservasi berstatus ' . $res['status'] . ' tidak dapat dibatalkan.');
            }

            $startTs = strtotime($res['tanggal'] . ' ' . $res['jam_mulai']);
            if (!$isAdmin && $res['status'] === 'Confirmed' && $startTs !== false && ($startTs - time()) < ($minHours * 3600)) {
                throw new RuntimeException("Batas pembatalan terlewati (minimal {$minHours} jam sebelum jam main). Hubungi Admin untuk bantuan.");
            }

            $schedId = (int) $res['schedule_id'];
            $slot = $this->schedules->findScheduleWithCourt($schedId, true);

            $this->reservations->updateStatus($reservasiId, 'Dibatalkan');
            if ($slot && in_array($slot['status_slot'], ['Ditahan', 'Terpesan'], true)) {
                $this->schedules->updateStatusSlot($schedId, 'Tersedia');
            }

            $note = 'Dibatalkan oleh ' . ($isAdmin ? 'Admin' : 'Penyewa');
            if (trim($alasan) !== '') {
                $note .= '. Alasan: ' . trim($alasan);
            }
            $this->reservations->addHistory($reservasiId, (string) $res['status'], 'Dibatalkan', $note, $aktorId);

            // Sesuaikan transaksi terkait dan pertahankan riwayat pembayaran.
            $activeTxn = $this->transactions->findActiveByReservationId($reservasiId, true);
            if ($activeTxn) {
                $txnId = (int) $activeTxn['id'];
                if (in_array($activeTxn['status'], ['Draft', 'Pending'], true)) {
                    $this->transactions->updateStatus($txnId, 'Batal');
                    $this->transactions->expirePendingPaymentsForTransaction($txnId);
                } elseif ($activeTxn['status'] === 'Lunas') {
                    // Catat penyesuaian pengembalian dana tanpa menghapus pembayaran yang sudah lunas.
                    $refund = DecimalMath::add(
                        $this->transactions->bookingCharge($activeTxn),
                        $this->reservations->prepareCancellationRefund($reservasiId)
                    );
                    $this->reservations->insertAdjustment(
                        $reservasiId,
                        null,
                        'Refund',
                        DecimalMath::cmp($refund, '0.00') >= 0 ? $refund : '0.00',
                        'Pending',
                        'Penyesuaian pembatalan reservasi Lunas: ' . ($alasan !== '' ? $alasan : 'Sesuai kebijakan'),
                        $aktorId,
                        $txnId,
                        (string) $activeTxn['nomor_transaksi']
                    );
                }
            }

            $audit->log($aktorId, 'BATALKAN_RESERVASI', 'reservations', $reservasiId, [
                'kode_booking' => $res['kode_booking'],
                'alasan' => $alasan,
                'status_sebelumnya' => $res['status'],
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function settleRefund(int $reservationId, int $adjustmentId, int $adminId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->reservations->findDetailedById($reservationId, true);
            $stmt = $this->pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='Admin' AND status='Aktif'");
            $stmt->execute([$adminId]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Hanya Admin aktif yang dapat menyelesaikan simulasi refund.');
            }
            if ($this->reservations->applyRefund($reservationId, $adjustmentId)) {
                (new AuditLogger($this->pdo))->log($adminId, 'REFUND_SIMULASI_SELESAI', 'booking_adjustments', $adjustmentId, ['reservation_id' => $reservationId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
