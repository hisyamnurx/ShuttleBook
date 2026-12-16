<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use DateTimeImmutable;
use PDO;

/**
 * Mengelola transaksi, rincian produk, penyewaan raket, pembayaran, dan invoice.
 */
final class TransactionRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return ?array<string, mixed> */
    public function findById(int $transactionId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM transactions WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findByNomor(string $nomor): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM transactions WHERE nomor_transaksi = :no LIMIT 1');
        $stmt->execute(['no' => trim($nomor)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findByCheckoutKey(string $checkoutKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM transactions WHERE checkout_key = :k LIMIT 1');
        $stmt->execute(['k' => $checkoutKey]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findActiveByReservationId(int $reservationId, bool $forUpdate = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM transactions WHERE active_reservation_id = :rid LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute(['rid' => $reservationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function insertTransaction(
        string $nomorTransaksi,
        int $userId,
        ?int $reservationId,
        string $subtotal,
        string $grandTotal,
        string $status,
        ?string $checkoutKey = null,
        ?string $paymentDeadlineAt = null,
        ?array $bookingSnapshot = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO transactions
                (nomor_transaksi, user_id, reservation_id, subtotal, grand_total, status, created_at, checkout_key, payment_deadline_at, booking_snapshot)
             VALUES
                (:no, :uid, :rid, :sub, :gt, :st, :cr, :ck, :dl, :snap)'
        );
        $stmt->execute([
            'no' => $nomorTransaksi,
            'uid' => $userId,
            'rid' => $reservationId,
            'sub' => $subtotal,
            'gt' => $grandTotal,
            'st' => $status,
            'cr' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'ck' => $checkoutKey,
            'dl' => $paymentDeadlineAt,
            'snap' => $bookingSnapshot ? json_encode($bookingSnapshot, JSON_UNESCAPED_UNICODE) : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateStatus(int $transactionId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE transactions SET status = :st WHERE id = :id');
        $stmt->execute(['st' => $status, 'id' => $transactionId]);
    }

    public function updateBookingCharge(int $transactionId, string $total, array $snapshot): void
    {
        $stmt = $this->pdo->prepare('UPDATE transactions SET subtotal = :subtotal, grand_total = :total, booking_snapshot = :snapshot WHERE id = :id');
        $stmt->execute(['subtotal' => $total, 'total' => $total, 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'id' => $transactionId]);
    }

    public function bookingCharge(array $transaction): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT CAST(:total AS DECIMAL(12,2))
             - COALESCE((SELECT SUM(subtotal) FROM transaction_items WHERE transaction_id = :product_tx), 0)
             - COALESCE((SELECT SUM(subtotal) FROM racket_rentals WHERE transaction_id = :racket_tx), 0)'
        );
        $stmt->execute(['total' => $transaction['grand_total'], 'product_tx' => $transaction['id'], 'racket_tx' => $transaction['id']]);
        return (string) $stmt->fetchColumn();
    }

    public function preserveBookingSnapshot(int $transactionId, array $snapshot): void
    {
        $stmt = $this->pdo->prepare('UPDATE transactions SET booking_snapshot = :snapshot WHERE id = :id AND booking_snapshot IS NULL');
        $stmt->execute(['snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'id' => $transactionId]);
    }

    public function insertProductItem(int $transactionId, int $productId, string $namaItem, int $qty, string $hargaSatuan): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO transaction_items (transaction_id, product_id, nama_item, qty, harga_satuan)
             VALUES (:tid, :pid, :nama, :qty, :harga)'
        );
        $stmt->execute([
            'tid' => $transactionId,
            'pid' => $productId,
            'nama' => $namaItem,
            'qty' => $qty,
            'harga' => $hargaSatuan,
        ]);
    }

    public function insertRacketRental(int $transactionId, int $racketId, string $namaItem, int $qty, string $hargaSewa): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO racket_rentals (transaction_id, racket_id, nama_item, qty, harga_satuan, qty_dikembalikan, returned_at)
             VALUES (:tid, :rid, :nama, :qty, :harga, 0, NULL)'
        );
        $stmt->execute([
            'tid' => $transactionId,
            'rid' => $racketId,
            'nama' => $namaItem,
            'qty' => $qty,
            'harga' => $hargaSewa,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function listProductItems(int $transactionId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ti.*, p.kode AS product_kode, p.satuan
             FROM transaction_items ti
             JOIN products p ON p.id = ti.product_id
             WHERE ti.transaction_id = :tid ORDER BY ti.id ASC'
        );
        $stmt->execute(['tid' => $transactionId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function listRacketRentals(int $transactionId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rr.*, rk.kode AS racket_kode, rk.nama AS racket_name
             FROM racket_rentals rr
             JOIN rackets rk ON rk.id = rr.racket_id
             WHERE rr.transaction_id = :tid ORDER BY rr.id ASC'
        );
        $stmt->execute(['tid' => $transactionId]);
        return $stmt->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findPaidPayment(int $transactionId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM payments WHERE transaction_id = :tid AND status = 'Paid' LIMIT 1"
        );
        $stmt->execute(['tid' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findLatestPayment(int $transactionId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payments WHERE transaction_id = :tid ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['tid' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findPaymentByGatewayRef(string $gatewayRef, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM payments WHERE gateway_ref = :ref LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['ref' => $gatewayRef]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function insertCashPayment(int $transactionId, string $nominal, string $uangDiterima, string $kembalian, int $adminId): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO payments (transaction_id, metode, gateway_ref, nominal, uang_diterima, kembalian, status, paid_at, diproses_oleh)
             VALUES (:tid, 'Cash', NULL, :nom, :terima, :kembali, 'Paid', :paid, :actor)"
        );
        $stmt->execute([
            'tid' => $transactionId,
            'nom' => $nominal,
            'terima' => $uangDiterima,
            'kembali' => $kembalian,
            'paid' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'actor' => $adminId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertPendingDigitalPayment(int $transactionId, string $metode, string $gatewayRef, string $nominal): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO payments (transaction_id, metode, gateway_ref, nominal, uang_diterima, kembalian, status, paid_at, diproses_oleh)
             VALUES (:tid, :metode, :ref, :nom, NULL, '0.00', 'Pending', NULL, NULL)"
        );
        $stmt->execute([
            'tid' => $transactionId,
            'metode' => $metode,
            'ref' => $gatewayRef,
            'nom' => $nominal,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updatePaymentStatus(int $paymentId, string $status, ?string $paidAt = null): void
    {
        $stmt = $this->pdo->prepare('UPDATE payments SET status = :st, paid_at = :pa WHERE id = :id');
        $stmt->execute(['st' => $status, 'pa' => $paidAt, 'id' => $paymentId]);
    }

    public function expirePendingPaymentsForTransaction(int $transactionId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE payments SET status = 'Expired' WHERE transaction_id = :tid AND status = 'Pending'"
        );
        $stmt->execute(['tid' => $transactionId]);
    }

    /** @return ?array<string, mixed> */
    public function findActiveInvoice(int $transactionId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoices WHERE transaction_id = :tid AND is_active = 1 LIMIT 1'
        );
        $stmt->execute(['tid' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function insertInvoice(int $transactionId, string $nomorInvoice, string $filePath): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoices (transaction_id, nomor_invoice, file_path, is_active, generated_at)
             VALUES (:tid, :no, :path, 1, :gen)'
        );
        $stmt->execute([
            'tid' => $transactionId,
            'no' => $nomorInvoice,
            'path' => $filePath,
            'gen' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Menampilkan daftar transaksi untuk riwayat pengguna atau antrean kasir Admin.
     *
     * @return list<array<string, mixed>>
     */
    public function listTransactions(?int $userId = null, string $search = '', string $status = '', string $dateFrom = '', string $dateTo = '', int $limit = 100): array
    {
        $sql = 'SELECT t.*, u.nama_lengkap AS user_name, u.username,
                       r.kode_booking, r.status AS reservation_status,
                       (SELECT COUNT(*) FROM reservation_slots rs WHERE rs.reservation_id=r.id) AS slot_count,
                       s.tanggal AS booking_date, s.jam_mulai, s.jam_selesai, c.nama AS court_name,
                       p.metode AS payment_metode, p.status AS payment_status, p.paid_at,
                       inv.nomor_invoice
                FROM transactions t
                JOIN users u ON u.id = t.user_id
                LEFT JOIN reservations r ON r.id = t.reservation_id
                LEFT JOIN schedules s ON s.id = r.schedule_id
                LEFT JOIN courts c ON c.id = s.court_id
                LEFT JOIN payments p ON p.id = (
                    SELECT p2.id FROM payments p2 WHERE p2.transaction_id = t.id ORDER BY (p2.status = \'Paid\') DESC, p2.id DESC LIMIT 1
                )
                LEFT JOIN invoices inv ON inv.transaction_id = t.id AND inv.is_active = 1
                WHERE 1=1';
        $params = [];
        if ($userId !== null) {
            $sql .= ' AND t.user_id = :uid';
            $params['uid'] = $userId;
        }
        if ($search !== '') {
            $sql .= ' AND (t.nomor_transaksi LIKE :q1 OR r.kode_booking LIKE :q2 OR u.nama_lengkap LIKE :q3)';
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        if ($status !== '') {
            $sql .= ' AND t.status = :st';
            $params['st'] = $status;
        }
        if ($dateFrom !== '') {
            $sql .= ' AND DATE(t.created_at) >= :dfrom';
            $params['dfrom'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $sql .= ' AND DATE(t.created_at) <= :dto';
            $params['dto'] = $dateTo;
        }
        $sql .= ' ORDER BY t.created_at DESC, t.id DESC LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
