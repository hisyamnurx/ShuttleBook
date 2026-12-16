<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use DateTimeImmutable;
use PDO;

/**
 * Mengelola reservasi, riwayat perubahan, penilaian, dan penyesuaian biaya.
 */
final class ReservationRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return ?array<string, mixed> */
    public function findDetailedById(int $reservationId, bool $forUpdate = false): ?array
    {
        // LIMIT pada subkueri memisahkan penguncian baris dari penggabungan tabel rincian.
        $source = $forUpdate
            ? '(SELECT * FROM reservations WHERE id = :id LIMIT 1 FOR UPDATE) r'
            : 'reservations r';
        $where = $forUpdate ? '' : 'WHERE r.id = :id';
        $sql = 'SELECT r.*, s.court_id, s.tanggal, s.jam_mulai, s.jam_selesai, s.status_slot,
                       c.nama AS court_name, c.harga_per_jam,
                       u.nama_lengkap AS user_name, u.email AS user_email, u.no_telp AS user_phone,
                       t.id AS transaction_id, t.nomor_transaksi, t.grand_total, t.status AS transaction_status,
                       rt.id AS rating_id, rt.nilai AS rating_nilai, rt.ulasan AS rating_ulasan
                FROM ' . $source . '
                JOIN schedules s ON s.id = r.schedule_id
                JOIN courts c ON c.id = s.court_id
                JOIN users u ON u.id = r.user_id
                LEFT JOIN transactions t ON t.reservation_id = r.id
                LEFT JOIN ratings rt ON rt.reservation_id = r.id
                ' . $where . '
                ORDER BY t.id DESC LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $reservationId]);
        $row = $stmt->fetch();
        return $row ? $this->withSlots([$row], $forUpdate)[0] : null;
    }

    /** Ambil seluruh slot dalam satu kueri. Reservasi lama tetap memakai schedule_id. */
    private function withSlots(array $rows, bool $lock = false): array
    {
        if (!$rows) return [];
        $ids = array_map('intval', array_column($rows, 'id'));
        $sql = 'SELECT rs.reservation_id, rs.schedule_id, rs.amount AS total_lapangan,
                       s.court_id, c.nama AS court_name, s.tanggal, s.jam_mulai, s.jam_selesai
                FROM reservation_slots rs JOIN schedules s ON s.id=rs.schedule_id
                JOIN courts c ON c.id=s.court_id
                WHERE rs.reservation_id IN (' . implode(',', $ids) . ')
                ORDER BY s.tanggal, s.jam_mulai, s.id';
        $groups = [];
        foreach ($this->pdo->query($sql . ($lock ? ' FOR UPDATE' : '')) as $part) {
            $groups[$part['reservation_id']][] = $part;
        }
        foreach ($rows as &$row) {
            $row['slots'] = $groups[$row['id']] ?? [];
            if (!empty($row['closed_snapshot'])) {
                $row = array_replace($row, json_decode($row['closed_snapshot'], true, 512, JSON_THROW_ON_ERROR));
            }
        }
        return $rows;
    }

    public function saveSlots(int $id, array $parts): void
    {
        $this->pdo->prepare('DELETE FROM reservation_slots WHERE reservation_id=?')->execute([$id]);
        $add = $this->pdo->prepare('INSERT INTO reservation_slots (reservation_id,schedule_id,amount) VALUES (?,?,?)');
        foreach ($parts as $part) {
            $add->execute([$id, $part['schedule_id'], $part['total_lapangan']]);
        }
    }

    public function changeSlotStatus(array $res, string $from, string $to): void
    {
        $ids = array_column($res['slots'] ?: [$res], 'schedule_id');
        sort($ids, SORT_NUMERIC);
        $stmt = $this->pdo->prepare('UPDATE schedules SET status_slot=? WHERE id=? AND status_slot=?');
        foreach ($ids as $id) {
            $stmt->execute([$to, $id, $from]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Status slot berubah. Muat ulang jadwal sebelum melanjutkan.');
            }
        }
    }

    public function hasActiveForSchedule(int $scheduleId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM reservations WHERE (schedule_id = :sid OR id IN (SELECT reservation_id FROM reservation_slots WHERE active_schedule_id=:other)) AND status IN ('Menunggu Pembayaran', 'Confirmed') LIMIT 1"
        );
        $stmt->execute(['sid' => $scheduleId, 'other' => $scheduleId]);
        return (bool) $stmt->fetchColumn();
    }

    public function insertReservation(string $kodeBooking, int $userId, int $scheduleId, string $totalLapangan, string $createdAt, string $expiresAt): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO reservations (kode_booking, user_id, schedule_id, status, total_lapangan, created_at, expires_at)
             VALUES (:kode, :uid, :sid, 'Menunggu Pembayaran', :tot, :cr, :ex)"
        );
        $stmt->execute([
            'kode' => $kodeBooking,
            'uid' => $userId,
            'sid' => $scheduleId,
            'tot' => $totalLapangan,
            'cr' => $createdAt,
            'ex' => $expiresAt,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public static function hasEnded(array $res, ?int $now = null): bool
    {
        $now ??= time();
        $zone = new \DateTimeZone('Asia/Jakarta');
        foreach (($res['slots'] ?? []) ?: [$res] as $part) {
            $end = new DateTimeImmutable($part['tanggal'] . ' ' . $part['jam_selesai'], $zone);
            if ($end->getTimestamp() > $now) return false;
        }
        return true;
    }

    public function updateStatus(int $reservationId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE reservations SET status = :st WHERE id = :id');
        $stmt->execute(['st' => $status, 'id' => $reservationId]);
        if (!in_array($status, ['Menunggu Pembayaran', 'Confirmed'], true)) {
            $res = $this->findDetailedById($reservationId, true);
            $snapshot = array_intersect_key($res, array_flip(['court_id','court_name','tanggal','jam_mulai','jam_selesai','slots']));
            $this->pdo->prepare('UPDATE reservations SET closed_snapshot=? WHERE id=? AND closed_snapshot IS NULL')
                ->execute([json_encode($snapshot, JSON_THROW_ON_ERROR), $reservationId]);
            $this->pdo->prepare('UPDATE reservation_slots SET active=0 WHERE reservation_id=?')->execute([$reservationId]);
        }
    }

    public function updateScheduleAndTotal(int $reservationId, int $newScheduleId, string $newTotalLapangan): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE reservations SET schedule_id = :sid, total_lapangan = :tot WHERE id = :id'
        );
        $stmt->execute([
            'sid' => $newScheduleId,
            'tot' => $newTotalLapangan,
            'id' => $reservationId,
        ]);
    }

    public function addHistory(int $reservationId, string $statusLama, string $statusBaru, string $catatan, int $changedBy): void
    {
        // Batasan ck_history_status mengharuskan status_lama berbeda dari status_baru.
        if ($statusLama === $statusBaru) {
            $statusBaru = $statusBaru . ' (Diperbarui)';
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservation_histories (reservation_id, status_lama, status_baru, catatan, changed_by, created_at)
             VALUES (:rid, :old, :new, :cat, :by, :cr)'
        );
        $stmt->execute([
            'rid' => $reservationId,
            'old' => substr($statusLama, 0, 30),
            'new' => substr($statusBaru, 0, 30),
            'cat' => $catatan,
            'by' => $changedBy,
            'cr' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function listHistories(int $reservationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.*, u.nama_lengkap AS actor_name, u.role AS actor_role
             FROM reservation_histories h
             JOIN users u ON u.id = h.changed_by
             WHERE h.reservation_id = :rid
             ORDER BY h.created_at DESC, h.id DESC'
        );
        $stmt->execute(['rid' => $reservationId]);
        return $stmt->fetchAll();
    }

    /**
     * Menampilkan reservasi dengan pilihan penyaringan berdasarkan pengguna, kata kunci, status, atau
     * tanggal.
     *
     * @return list<array<string, mixed>>
     */
    public function listFiltered(?int $userId = null, string $search = '', string $status = '', string $dateFrom = '', string $dateTo = '', int $limit = 100): array
    {
        $sql = 'SELECT r.*, s.court_id, s.tanggal, s.jam_mulai, s.jam_selesai, s.status_slot,
                       c.nama AS court_name, u.nama_lengkap AS user_name, u.username,
                       t.id AS transaction_id, t.nomor_transaksi, t.grand_total, t.status AS transaction_status,
                       rt.id AS rating_id, rt.nilai AS rating_nilai,
                       inv.nomor_invoice
                FROM reservations r
                JOIN schedules s ON s.id = r.schedule_id
                JOIN courts c ON c.id = s.court_id
                JOIN users u ON u.id = r.user_id
                LEFT JOIN transactions t ON t.id = (
                    SELECT t2.id FROM transactions t2 WHERE t2.reservation_id = r.id ORDER BY t2.id DESC LIMIT 1
                )
                LEFT JOIN ratings rt ON rt.reservation_id = r.id
                LEFT JOIN invoices inv ON inv.transaction_id = t.id AND inv.is_active = 1
                WHERE 1=1';
        $params = [];
        if ($userId !== null) {
            $sql .= ' AND r.user_id = :uid';
            $params['uid'] = $userId;
        }
        if ($search !== '') {
            $sql .= ' AND (r.kode_booking LIKE :q1 OR u.nama_lengkap LIKE :q2 OR (r.closed_snapshot IS NULL AND
                (c.nama LIKE :q3 OR EXISTS (SELECT 1 FROM reservation_slots rs JOIN schedules ss ON ss.id=rs.schedule_id
                    JOIN courts cc ON cc.id=ss.court_id WHERE rs.reservation_id=r.id AND cc.nama LIKE :secondary)))
                OR JSON_SEARCH(r.closed_snapshot, \'one\', :historical, NULL, \'$.court_name\', \'$.slots[*].court_name\') IS NOT NULL OR t.nomor_transaksi LIKE :q4)';
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $params['secondary'] = $params['historical'] = $like;
            $params['q4'] = $like;
        }
        if ($status !== '') {
            $sql .= ' AND r.status = :st';
            $params['st'] = $status;
        }
        if ($dateFrom !== '') {
            $sql .= ' AND s.tanggal >= :dfrom';
            $params['dfrom'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $sql .= ' AND s.tanggal <= :dto';
            $params['dto'] = $dateTo;
        }
        $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $this->withSlots($stmt->fetchAll(), false);
    }

    /** @return list<array<string, mixed>> */
    public function findExpiredHolds(?int $onlyScheduleId = null): array
    {
        $sql = "SELECT id, schedule_id, user_id, kode_booking FROM reservations
                WHERE status = 'Menunggu Pembayaran' AND expires_at <= :now";
        $params = ['now' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s')];
        if ($onlyScheduleId !== null) {
            $sql .= ' AND (schedule_id = :sid OR id IN (SELECT reservation_id FROM reservation_slots WHERE active_schedule_id=:other))';
            $params['other'] = $onlyScheduleId;
            $params['sid'] = $onlyScheduleId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id');
        $stmt->execute($params);
        $expired = [];
        foreach ($stmt->fetchAll() as $candidate) {
            $row = $this->findDetailedById((int) $candidate['id'], true);
            if ($row && $row['status'] === 'Menunggu Pembayaran' && $row['expires_at'] <= $params['now']) {
                $expired[] = $row;
            }
        }
        return $expired;
    }

    public function insertRating(int $reservationId, int $userId, int $courtId, int $nilai, string $ulasan): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ratings (reservation_id, user_id, court_id, nilai, ulasan, created_at)
             VALUES (:rid, :uid, :cid, :val, :ul, :cr)'
        );
        $stmt->execute([
            'rid' => $reservationId,
            'uid' => $userId,
            'cid' => $courtId,
            'val' => $nilai,
            'ul' => $ulasan,
            'cr' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function listRecentRatings(int $limit = 6): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rt.*, u.nama_lengkap AS user_name, c.nama AS court_name
             FROM ratings rt
             JOIN users u ON u.id = rt.user_id
             JOIN courts c ON c.id = rt.court_id
             ORDER BY rt.created_at DESC, rt.id DESC LIMIT ' . (int) $limit
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function insertAdjustment(int $reservationId, ?int $targetSlotId, string $type, string $amount, string $status, string $reason, int $createdBy, ?int $txnId = null, ?string $reference = null): void
    {
        $now = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO booking_adjustments (reservation_id, target_slot_id, type, amount, status, reason, reference, transaction_id, created_by, created_at, applied_at)
             VALUES (:rid, :tsid, :tp, :amt, :st, :rs, :ref, :tid, :by, :cr, :ap)'
        );
        $stmt->execute([
            'rid' => $reservationId,
            'tsid' => $targetSlotId,
            'tp' => $type,
            'amt' => $amount,
            'st' => $status,
            'rs' => mb_substr($reason, 0, 255),
            'ref' => $reference,
            'tid' => $txnId,
            'by' => $createdBy,
            'cr' => $now,
            'ap' => $status === 'Applied' ? $now : null,
        ]);
    }

    public function listAdjustments(int $reservationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.*, COALESCE(a.reference, t.nomor_transaksi, (
                SELECT h.nomor_transaksi FROM transactions h WHERE h.reservation_id=a.reservation_id AND h.status='Lunas' LIMIT 1
             )) AS transaction_reference, u.nama_lengkap AS actor_name, fin.nama_lengkap AS applied_by
             FROM booking_adjustments a
             LEFT JOIN transactions t ON t.id=a.transaction_id
             JOIN users u ON u.id=a.created_by
             LEFT JOIN audit_logs l ON l.entity='booking_adjustments' AND l.entity_id=a.id AND l.aksi='REFUND_SIMULASI_SELESAI'
             LEFT JOIN users fin ON fin.id=l.user_id
             WHERE a.reservation_id=? ORDER BY a.id"
        );
        $stmt->execute([$reservationId]);
        return $stmt->fetchAll();
    }

    public function prepareCancellationRefund(int $reservationId): string
    {
        $stmt = $this->pdo->prepare("UPDATE booking_adjustments SET status='Closed'
            WHERE reservation_id=? AND type='Reschedule' AND status='Pending' AND amount<0");
        $stmt->execute([$reservationId]);
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM booking_adjustments
            WHERE reservation_id=? AND type='Reschedule' AND status='Applied'");
        $stmt->execute([$reservationId]);
        return (string) $stmt->fetchColumn();
    }

    public function applyRefund(int $reservationId, int $adjustmentId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE booking_adjustments SET status='Applied', applied_at=?
            WHERE id=? AND reservation_id=? AND status='Pending' AND (type='Refund' OR (type='Reschedule' AND amount<0))");
        $stmt->execute([date('Y-m-d H:i:s'), $adjustmentId, $reservationId]);
        return $stmt->rowCount() === 1;
    }
}
