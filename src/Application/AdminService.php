<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use ShuttleBook\Infrastructure\{AuditLogger, DecimalMath};
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository, TransactionRepository};

/**
 * Mengelola lapangan, jadwal, dan perubahan status reservasi oleh Admin.
 */
final class AdminService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CourtScheduleRepository $schedules,
        private readonly ReservationRepository $reservations,
        private readonly TransactionRepository $transactions,
        private readonly BookingService $bookingService
    ) {}

    public function saveCourt(?int $id, array $input, int $adminId): int
    {
        $nama = trim((string) ($input['nama'] ?? ''));
        $deskripsi = trim((string) ($input['deskripsi'] ?? ''));
        $harga = DecimalMath::parseStrictMoney((string) ($input['harga_per_jam'] ?? ''), true, false);
        $status = in_array($input['status'] ?? 'Aktif', ['Aktif', 'Nonaktif'], true) ? (string) $input['status'] : 'Aktif';

        if ($nama === '' || mb_strlen($nama) > 100) {
            throw new InvalidArgumentException('Nama lapangan wajib diisi (maks. 100 karakter).');
        }
        if ($this->schedules->existsCourtName($nama, $id)) {
            throw new InvalidArgumentException("Nama lapangan '{$nama}' sudah terdaftar.");
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            if ($id === null || $id <= 0) {
                $newId = $this->schedules->createCourt($nama, $deskripsi, $harga, $status);
                $audit->log($adminId, 'TAMBAH_LAPANGAN', 'courts', $newId, ['nama' => $nama, 'harga' => $harga, 'status' => $status]);
                $this->pdo->commit();
                return $newId;
            }
            $existing = $this->schedules->findCourtById($id);
            if (!$existing) {
                throw new RuntimeException('Lapangan tidak ditemukan.');
            }
            $this->schedules->updateCourt($id, $nama, $deskripsi, $harga, $status);
            $audit->log($adminId, 'UBAH_LAPANGAN', 'courts', $id, ['nama' => $nama, 'harga' => $harga, 'status' => $status]);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new \RuntimeException('Pesanan sedang diproses. Periksa status terbaru sebelum mencoba lagi.', 0, $e);
            }
            throw $e;
        }
    }

    public function saveSchedule(?int $scheduleId, int $courtId, string $tanggal, string $jamMulai, string $jamSelesai, string $statusSlot, int $adminId): int
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', trim($tanggal));
        if (!$dt || $dt->format('Y-m-d') !== trim($tanggal)) {
            throw new InvalidArgumentException('Format tanggal slot tidak valid.');
        }
        $start = self::normalizeTime($jamMulai);
        $end = self::normalizeTime($jamSelesai);
        if ($end <= $start) {
            throw new InvalidArgumentException('Jam selesai harus lebih besar dari jam mulai.');
        }
        if ($start < '06:00:00' || $end > '23:00:00') {
            throw new InvalidArgumentException('Pilih waktu dalam jam operasional 06.00-23.00.');
        }
        if (!in_array($statusSlot, ['Tersedia', 'Maintenance'], true)) {
            throw new InvalidArgumentException('Admin hanya dapat mengatur slot ke status Tersedia atau Maintenance.');
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            if ($scheduleId === null || $scheduleId <= 0) {
                $court = $this->schedules->findCourtById($courtId, true);
                if (!$court) {
                    throw new RuntimeException('Lapangan tidak ditemukan.');
                }
                if ($this->schedules->hasOverlap($courtId, $tanggal, $start, $end)) {
                    throw new InvalidArgumentException('Slot jadwal bertabrakan/tumpang tindih dengan slot lain pada lapangan dan tanggal tersebut.');
                }
                $newId = $this->schedules->createSchedule($courtId, $tanggal, $start, $end, $statusSlot);
                $audit->log($adminId, 'TAMBAH_JADWAL', 'schedules', $newId, ['court_id' => $courtId, 'tanggal' => $tanggal, 'jam' => "{$start}-{$end}", 'status' => $statusSlot]);
                $this->pdo->commit();
                return $newId;
            }

            $this->schedules->lockCourts([$scheduleId]);
            $existing = $this->schedules->findScheduleWithCourt($scheduleId, true);
            if (!$existing) {
                throw new RuntimeException('Slot jadwal tidak ditemukan.');
            }
            if ($existing['tanggal'] . ' ' . $existing['jam_mulai'] <= date('Y-m-d H:i:s')) {
                throw new RuntimeException('Slot yang sudah dimulai tidak dapat diubah.');
            }
            if ($this->reservations->hasActiveForSchedule($scheduleId) || in_array($existing['status_slot'], ['Ditahan', 'Terpesan'], true)) {
                throw new RuntimeException('Slot memiliki reservasi aktif dan tidak dapat diubah status atau waktunya secara langsung.');
            }
            if ($this->schedules->hasOverlap((int) $existing['court_id'], (string) $existing['tanggal'], $start, $end, $scheduleId)) {
                throw new InvalidArgumentException('Perubahan jam bertabrakan/tumpang tindih dengan slot jadwal lain.');
            }
            $this->schedules->updateSchedule($scheduleId, $start, $end, $statusSlot);
            $audit->log($adminId, 'UBAH_JADWAL', 'schedules', $scheduleId, ['jam' => "{$start}-{$end}", 'status' => $statusSlot]);
            $this->pdo->commit();
            return $scheduleId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new \RuntimeException('Pesanan sedang diproses. Periksa status terbaru sebelum mencoba lagi.', 0, $e);
            }
            throw $e;
        }
    }

    /**
     * Membuat slot per jam tanpa tumpang tindih pada rentang tanggal untuk satu lapangan.
     */
    public function generateBatchSchedules(int $courtId, string $dateStart, string $dateEnd, int $hourStart, int $hourEnd, int $adminId): int
    {
        $d1 = DateTimeImmutable::createFromFormat('Y-m-d', trim($dateStart));
        $d2 = DateTimeImmutable::createFromFormat('Y-m-d', trim($dateEnd));
        if (!$d1 || !$d2 || $d2 < $d1) {
            throw new InvalidArgumentException('Rentang tanggal generator jadwal tidak valid.');
        }
        if ($d1->diff($d2)->days > 31) {
            throw new InvalidArgumentException('Generator massal dibatasi maksimal 31 hari per proses.');
        }
        if ($hourStart < 6 || $hourEnd > 23 || $hourEnd <= $hourStart) {
            throw new InvalidArgumentException('Rentang jam operasional harus antara 06:00 hingga 23:00.');
        }
        $created = 0;
        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $court = $this->schedules->findCourtById($courtId, true);
            if (!$court) {
                throw new RuntimeException('Lapangan tidak ditemukan.');
            }
    
            $cursor = $d1;
            while ($cursor <= $d2) {
                $tgl = $cursor->format('Y-m-d');
                for ($h = $hourStart; $h < $hourEnd; $h++) {
                    $s = sprintf('%02d:00:00', $h);
                    $e = sprintf('%02d:00:00', $h + 1);
                    if (!$this->schedules->hasOverlap($courtId, $tgl, $s, $e)) {
                        $this->schedules->createSchedule($courtId, $tgl, $s, $e, 'Tersedia');
                        $created++;
                    }
                }
                $cursor = $cursor->modify('+1 day');
            }
            $audit->log($adminId, 'GENERATE_JADWAL_BATCH', 'courts', $courtId, [
                'date_start' => $dateStart,
                'date_end' => $dateEnd,
                'created_slots' => $created,
            ]);
            $this->pdo->commit();
            return $created;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new \RuntimeException('Pesanan sedang diproses. Periksa status terbaru sebelum mencoba lagi.', 0, $e);
            }
            throw $e;
        }
    }

    /**
     * Memastikan perubahan status reservasi oleh Admin mengikuti aturan yang berlaku.
     */
    public function transitionReservationStatus(int $reservationId, string $targetStatus, int $adminId, string $catatan = ''): void
    {
        if ($targetStatus === 'Dibatalkan') {
            $this->bookingService->batalkan($reservationId, $adminId, $catatan, true);
            return;
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $res = $this->reservations->findDetailedById($reservationId, true);
            if (!$res) {
                throw new RuntimeException('Data reservasi tidak ditemukan.');
            }
            $current = (string) $res['status'];

            // Perubahan status yang dapat dilakukan Admin
            // Confirmed -> Selesai adalah satu-satunya jalur penyelesaian reservasi.
            // Perubahan Menunggu Pembayaran -> Confirmed harus melalui pelunasan tunai atau digital di TransaksiService.
            if ($targetStatus === 'Selesai') {
                if ($current !== 'Confirmed') {
                    throw new InvalidArgumentException("Transisi tidak valid: hanya reservasi berstatus Confirmed yang dapat diselesaikan (status saat ini: {$current}).");
                }
                if (!ReservationRepository::hasEnded($res)) {
                    throw new InvalidArgumentException('Semua sesi harus berakhir sebelum reservasi diselesaikan.');
                }
                $this->reservations->updateStatus($reservationId, 'Selesai');
                $note = trim($catatan) !== '' ? trim($catatan) : 'Sesi permainan selesai diverifikasi Admin.';
                $this->reservations->addHistory($reservationId, $current, 'Selesai', $note, $adminId);
                $audit->log($adminId, 'SELESAIKAN_RESERVASI', 'reservations', $reservationId, ['dari' => $current, 'ke' => 'Selesai']);
                $this->pdo->commit();
                return;
            }

            throw new InvalidArgumentException("Transisi status dari '{$current}' ke '{$targetStatus}' tidak diizinkan. Gunakan Kasir / POS untuk pelunasan.");
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new \RuntimeException('Pesanan sedang diproses. Periksa status terbaru sebelum mencoba lagi.', 0, $e);
            }
            throw $e;
        }
    }

    private static function normalizeTime(string $time): string
    {
        $t = trim($time);
        if (preg_match('/^(\d{2}):(\d{2})$/', $t, $m)) {
            $t = "{$m[1]}:{$m[2]}:00";
        }
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $t)) {
            throw new InvalidArgumentException("Format jam tidak valid: {$time}");
        }
        return $t;
    }
}
