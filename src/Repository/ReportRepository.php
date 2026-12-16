<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use PDO;

/**
 * Membaca data agregat untuk dasbor dan laporan Admin. Setiap transaksi Lunas menyumbang
 * pendapatan satu kali.
 */
final class ReportRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string, mixed> */
    public function getRevenueSummary(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(t.id) AS total_transaksi_lunas,
                COALESCE(SUM(t.grand_total), 0) AS total_pendapatan,
                COALESCE(SUM(t.grand_total - COALESCE(p.total_produk, 0) - COALESCE(k.total_sewa, 0)), 0) AS pendapatan_booking,
                COALESCE(SUM(COALESCE(p.total_produk, 0)), 0) AS pendapatan_produk,
                COALESCE(SUM(COALESCE(k.total_sewa, 0)), 0) AS pendapatan_sewa
             FROM transactions t
             LEFT JOIN (
                SELECT transaction_id, SUM(subtotal) AS total_produk FROM transaction_items GROUP BY transaction_id
             ) p ON p.transaction_id = t.id
             LEFT JOIN (
                SELECT transaction_id, SUM(subtotal) AS total_sewa FROM racket_rentals GROUP BY transaction_id
             ) k ON k.transaction_id = t.id
             WHERE t.status = 'Lunas' AND DATE(t.created_at) BETWEEN :dfrom AND :dto"
        );
        $stmt->execute(['dfrom' => $dateFrom, 'dto' => $dateTo]);
        return $stmt->fetch() ?: [
            'total_transaksi_lunas' => 0,
            'total_pendapatan' => '0.00',
            'pendapatan_booking' => '0.00',
            'pendapatan_produk' => '0.00',
            'pendapatan_sewa' => '0.00',
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getDailyRevenueSeries(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE(created_at) AS tgl, COUNT(*) AS jumlah_trx, COALESCE(SUM(grand_total), 0) AS total
             FROM transactions
             WHERE status = 'Lunas' AND DATE(created_at) BETWEEN :dfrom AND :dto
             GROUP BY DATE(created_at)
             ORDER BY tgl ASC"
        );
        $stmt->execute(['dfrom' => $dateFrom, 'dto' => $dateTo]);
        return $stmt->fetchAll();
    }

    public function getAdjustmentSummary(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN status='Pending' AND (type='Refund' OR amount<0)
                            AND DATE(created_at) BETWEEN :pending_from AND :pending_to THEN ABS(amount) ELSE 0 END),0) refund_pending,
                    COALESCE(SUM(CASE WHEN status='Applied' AND (type='Refund' OR amount<0) THEN ABS(amount) ELSE 0 END),0) refund_applied,
                    COALESCE(SUM(CASE WHEN status='Applied' AND type='Reschedule' AND amount>0 THEN amount ELSE 0 END),0) extra_applied
             FROM booking_adjustments
             WHERE status='Pending' OR (status='Applied' AND DATE(applied_at) BETWEEN :applied_from AND :applied_to)"
        );
        $stmt->execute(['pending_from' => $dateFrom, 'pending_to' => $dateTo, 'applied_from' => $dateFrom, 'applied_to' => $dateTo]);
        return $stmt->fetch();
    }

    /** @return list<array<string, mixed>> */
    public function getBookingReport(string $dateFrom, string $dateTo, ?int $courtId = null, string $status = ''): array
    {
        $sql = 'SELECT c.nama AS court_name, r.status, COUNT(DISTINCT r.id) AS jumlah,
                       COALESCE(SUM(COALESCE(rs.amount,r.total_lapangan)), 0) AS nilai_lapangan
                FROM reservations r
                LEFT JOIN reservation_slots rs ON rs.reservation_id=r.id
                JOIN schedules s ON s.id = COALESCE(rs.schedule_id,r.schedule_id)
                JOIN courts c ON c.id = s.court_id
                WHERE s.tanggal BETWEEN :dfrom AND :dto';
        $params = ['dfrom' => $dateFrom, 'dto' => $dateTo];
        if ($courtId !== null && $courtId > 0) {
            $sql .= ' AND c.id = :cid';
            $params['cid'] = $courtId;
        }
        if ($status !== '') {
            $sql .= ' AND r.status = :st';
            $params['st'] = $status;
        }
        $sql .= ' GROUP BY c.id, c.nama, r.status ORDER BY c.id ASC, jumlah DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function getProductsSoldReport(string $dateFrom, string $dateTo, ?int $productId = null): array
    {
        $sql = "SELECT p.kode, p.nama, p.satuan, COALESCE(SUM(ti.qty), 0) AS total_qty, COALESCE(SUM(ti.subtotal), 0) AS total_nilai
                FROM transaction_items ti
                JOIN transactions t ON t.id = ti.transaction_id
                JOIN products p ON p.id = ti.product_id
                WHERE t.status = 'Lunas' AND DATE(t.created_at) BETWEEN :dfrom AND :dto";
        $params = ['dfrom' => $dateFrom, 'dto' => $dateTo];
        if ($productId !== null && $productId > 0) {
            $sql .= ' AND p.id = :pid';
            $params['pid'] = $productId;
        }
        $sql .= ' GROUP BY p.id, p.kode, p.nama, p.satuan ORDER BY total_nilai DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function getRacketRentalReport(string $dateFrom, string $dateTo, ?int $racketId = null): array
    {
        $sql = "SELECT rk.kode, rk.nama, COALESCE(SUM(rr.qty), 0) AS total_sewa_qty,
                       COALESCE(SUM(rr.qty_dikembalikan), 0) AS total_kembali_qty,
                       COALESCE(SUM(rr.subtotal), 0) AS total_nilai
                FROM racket_rentals rr
                JOIN transactions t ON t.id = rr.transaction_id
                JOIN rackets rk ON rk.id = rr.racket_id
                WHERE t.status = 'Lunas' AND DATE(t.created_at) BETWEEN :dfrom AND :dto";
        $params = ['dfrom' => $dateFrom, 'dto' => $dateTo];
        if ($racketId !== null && $racketId > 0) {
            $sql .= ' AND rk.id = :rkid';
            $params['rkid'] = $racketId;
        }
        $sql .= ' GROUP BY rk.id, rk.kode, rk.nama ORDER BY total_nilai DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function getCourtUtilizationReport(string $dateFrom, string $dateTo, ?int $courtId = null): array
    {
        $sql = "SELECT c.id, c.nama AS court_name,
                       COUNT(s.id) AS total_slot,
                       SUM(CASE WHEN s.status_slot IN ('Terpesan', 'Ditahan') THEN 1 ELSE 0 END) AS slot_terpakai,
                       SUM(CASE WHEN s.status_slot = 'Tersedia' THEN 1 ELSE 0 END) AS slot_tersedia,
                       SUM(CASE WHEN s.status_slot = 'Maintenance' THEN 1 ELSE 0 END) AS slot_maintenance
                FROM courts c
                LEFT JOIN schedules s ON s.court_id = c.id AND s.tanggal BETWEEN :dfrom AND :dto
                WHERE 1=1";
        $params = ['dfrom' => $dateFrom, 'dto' => $dateTo];
        if ($courtId !== null && $courtId > 0) {
            $sql .= ' AND c.id = :cid';
            $params['cid'] = $courtId;
        }
        $sql .= ' GROUP BY c.id, c.nama ORDER BY c.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed> */
    public function getDashboardOperationalSnapshot(string $today): array
    {
        $revToday = $this->getRevenueSummary($today, $today);

        $pendingCount = (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();
        $resToday = (int) $this->pdo->prepare("SELECT COUNT(*) FROM reservations r JOIN schedules s ON s.id = r.schedule_id WHERE s.tanggal = :t")->execute(['t' => $today]);
        $stmtRes = $this->pdo->prepare("SELECT COUNT(*) FROM reservations r JOIN schedules s ON s.id = r.schedule_id WHERE s.tanggal = :t");
        $stmtRes->execute(['t' => $today]);
        $resToday = (int) $stmtRes->fetchColumn();

        $stmtWait = $this->pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'Menunggu Pembayaran'");
        $waitingPaymentCount = (int) $stmtWait->fetchColumn();

        $stmtUtil = $this->pdo->prepare(
            "SELECT COUNT(*) AS total_slot,
                    SUM(CASE WHEN status_slot IN ('Terpesan','Ditahan') THEN 1 ELSE 0 END) AS used_slot
             FROM schedules WHERE tanggal = :t"
        );
        $stmtUtil->execute(['t' => $today]);
        $util = $stmtUtil->fetch() ?: ['total_slot' => 0, 'used_slot' => 0];

        $lowStock = $this->pdo->query("SELECT id, kode, nama, satuan, stok, stockmin FROM products WHERE status = 'Aktif' AND stok <= stockmin ORDER BY stok ASC")->fetchAll();
        $maintSlots = $this->pdo->prepare("SELECT s.id, s.tanggal, s.jam_mulai, s.jam_selesai, c.nama AS court_name FROM schedules s JOIN courts c ON c.id = s.court_id WHERE s.status_slot = 'Maintenance' AND s.tanggal >= :t ORDER BY s.tanggal ASC LIMIT 5");
        $maintSlots->execute(['t' => $today]);

        $posTodayStmt = $this->pdo->prepare("SELECT COUNT(*) AS cnt, SUM(CASE WHEN EXISTS(SELECT 1 FROM payments p WHERE p.transaction_id=t.id AND p.metode='Cash' AND p.status='Paid') THEN 1 ELSE 0 END) AS cash_cnt FROM transactions t WHERE DATE(t.created_at) = :t");
        $posTodayStmt->execute(['t' => $today]);
        $posStats = $posTodayStmt->fetch() ?: ['cnt' => 0, 'cash_cnt' => 0];

        return [
            'revenue_today' => $revToday,
            'pending_transactions' => $pendingCount,
            'reservations_today' => $resToday,
            'waiting_payment' => $waitingPaymentCount,
            'total_slots_today' => (int) ($util['total_slot'] ?? 0),
            'used_slots_today' => (int) ($util['used_slot'] ?? 0),
            'low_stock_products' => $lowStock,
            'maintenance_slots' => $maintSlots->fetchAll(),
            'pos_today_count' => (int) ($posStats['cnt'] ?? 0),
            'cash_today_count' => (int) ($posStats['cash_cnt'] ?? 0),
        ];
    }
}
