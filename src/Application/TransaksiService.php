<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use ShuttleBook\Infrastructure\{AuditLogger, DecimalMath, PaymentGatewayMock, PdfInvoiceGenerator};
use ShuttleBook\Repository\{CourtScheduleRepository, InventoryRepository, ReservationRepository, TransactionRepository};

/**
 * Menangani konfirmasi pesanan, pembayaran tunai, hasil simulasi pembayaran digital, dan invoice
 * PDF. Pelunasan mengikuti aturan Tugas 9 dan hanya diproses sekali.
 */
final class TransaksiService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly TransactionRepository $transactions,
        private readonly ReservationRepository $reservations,
        private readonly CourtScheduleRepository $schedules,
        private readonly InventoryRepository $inventory,
        private readonly ExpiryService $expiryService,
        private readonly PaymentGatewayMock $gateway,
        private readonly PdfInvoiceGenerator $pdfGenerator
    ) {}

    /**
     * Menyimpan keranjang sebagai transaksi Pending beserta rincian produk dan sewa raket berdasarkan
     * harga di server.
     *
     * @param array<int, int> $productQtys Jumlah per ID produk.
     * @param array<int, int> $racketQtys Jumlah per ID raket.
     * @return array<string, mixed>
     */
    public function checkout(int $userId, ?int $reservationId, array $productQtys, array $racketQtys, ?string $checkoutKey = null, ?int $replaceId = null, ?string $expectedTotal = null): array
    {
        if ($reservationId === null && $productQtys === [] && $racketQtys === []) {
            throw new InvalidArgumentException('Keranjang kosong. Pilih jadwal booking, raket, atau produk terlebih dahulu.');
        }

        if ($checkoutKey !== null && $checkoutKey !== '') {
            $existingByKey = $this->transactions->findByCheckoutKey($checkoutKey);
            if ($existingByKey) {
                return $existingByKey;
            }
        }

        $audit = new AuditLogger($this->pdo);

        $this->pdo->beginTransaction();
        try {
            $courtAmount = '0.00';
            $bookingSnapshot = null;
            $deadlineAt = null;
            $existingPendingForRes = null;

            if ($reservationId !== null) {
                $res = $this->reservations->findDetailedById($reservationId, true);
                if (!$res) {
                    throw new RuntimeException('Reservasi tidak ditemukan.');
                }
                if ((int) $res['user_id'] !== $userId) {
                    throw new RuntimeException('Reservasi bukan milik akun ini.');
                }
                $this->expiryService->releaseExpiredHolds((int) $res['schedule_id']);
                $res = $this->reservations->findDetailedById($reservationId, true);
                if (!$res || $res['status'] !== 'Menunggu Pembayaran') {
                    throw new RuntimeException('Reservasi sudah tidak dalam status Menunggu Pembayaran.');
                }

                // Hindari benturan kunci active_reservation_id jika reservasi sudah memiliki transaksi Pending.
                $activeTxn = $this->transactions->findActiveByReservationId($reservationId, true);
                if ($activeTxn) {
                    if ($activeTxn['status'] === 'Lunas') {
                        throw new RuntimeException('Reservasi ini sudah memiliki transaksi Lunas.');
                    }
                    // Gunakan kembali transaksi Pending jika tidak ada tambahan barang.
                    $existingPendingForRes = $activeTxn;
                }

                $courtAmount = (string) $res['total_lapangan'];
                $deadlineAt = (string) $res['expires_at'];
                $bookingSnapshot = [
                    'name' => $res['court_name'],
                    'date' => $res['tanggal'],
                    'start' => $res['jam_mulai'],
                    'end' => $res['jam_selesai'],
                    'amount' => $courtAmount,
                    'slots' => $res['slots'],
                ];
            }

            if ($expectedTotal !== null && (int) ($existingPendingForRes['id'] ?? 0) !== (int) $replaceId) {
                throw new RuntimeException('Tagihan berubah. Periksa kembali rincian pembayaran.');
            }
            if ($existingPendingForRes !== null) {
                // Batalkan transaksi Pending lama agar rincian pesanan baru sesuai dengan isi keranjang.
                if ($replaceId !== null || $productQtys !== [] || $racketQtys !== []) {
                    $this->transactions->updateStatus((int) $existingPendingForRes['id'], 'Batal');
                    $this->transactions->expirePendingPaymentsForTransaction((int) $existingPendingForRes['id']);
                } else {
                    $this->pdo->commit();
                    return $existingPendingForRes;
                }
            }

            $totalProducts = '0.00';
            $lockedProducts = [];
            foreach ($productQtys as $pid => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    throw new InvalidArgumentException('Jumlah produk harus bilangan bulat positif.');
                }
                $prod = $this->inventory->findProductById((int) $pid, true);
                if (!$prod || $prod['status'] !== 'Aktif') {
                    throw new RuntimeException('Produk tidak tersedia.');
                }
                if ((int) $prod['stok'] < $qty) {
                    throw new RuntimeException("Stok {$prod['nama']} tidak mencukupi (tersedia {$prod['stok']}).");
                }
                $totalProducts = DecimalMath::add($totalProducts, DecimalMath::mulQty((string) $prod['harga'], $qty));
                $lockedProducts[] = ['row' => $prod, 'qty' => $qty];
            }

            $totalRackets = '0.00';
            $lockedRackets = [];
            foreach ($racketQtys as $rid => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    throw new InvalidArgumentException('Jumlah sewa raket harus bilangan bulat positif.');
                }
                $rkt = $this->inventory->findRacketById((int) $rid, true);
                if (!$rkt || $rkt['status'] !== 'Aktif') {
                    throw new RuntimeException('Raket tidak tersedia.');
                }
                if ((int) $rkt['stok'] < $qty) {
                    throw new RuntimeException("Stok {$rkt['nama']} tidak mencukupi (tersedia {$rkt['stok']}).");
                }
                $totalRackets = DecimalMath::add($totalRackets, DecimalMath::mulQty((string) $rkt['harga_sewa'], $qty));
                $lockedRackets[] = ['row' => $rkt, 'qty' => $qty];
            }

            $grandTotal = DecimalMath::add($courtAmount, DecimalMath::add($totalProducts, $totalRackets));
            if ($expectedTotal !== null && DecimalMath::cmp($grandTotal, $expectedTotal) !== 0) {
                throw new RuntimeException('Harga berubah. Periksa kembali total checkout.');
            }
            if (DecimalMath::cmp($grandTotal, '0.00') <= 0) {
                throw new InvalidArgumentException('Total transaksi harus lebih dari Rp0.');
            }

            $nomor = 'TRX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $txnId = $this->transactions->insertTransaction(
                $nomor,
                $userId,
                $reservationId,
                $grandTotal,
                $grandTotal,
                'Pending',
                $checkoutKey,
                $deadlineAt,
                $bookingSnapshot
            );

            foreach ($lockedProducts as $lp) {
                $p = $lp['row'];
                $this->transactions->insertProductItem($txnId, (int) $p['id'], (string) $p['nama'], $lp['qty'], (string) $p['harga']);
            }
            foreach ($lockedRackets as $lr) {
                $r = $lr['row'];
                $this->transactions->insertRacketRental($txnId, (int) $r['id'], (string) $r['nama'], $lr['qty'], (string) $r['harga_sewa']);
            }

            $audit->log($userId, 'CHECKOUT_TRANSAKSI', 'transactions', $txnId, [
                'nomor_transaksi' => $nomor,
                'reservation_id' => $reservationId,
                'grand_total' => $grandTotal,
            ]);

            $txn = $this->transactions->findById($txnId);
            $this->pdo->commit();
            return $txn ?? ['id' => $txnId, 'nomor_transaksi' => $nomor, 'grand_total' => $grandTotal, 'status' => 'Pending'];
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
     * Memproses pelunasan tunai oleh Admin sesuai ketentuan Tugas 9.
     *
     * @return array<string, mixed>
     */
    public function bayarCash(int $transaksiId, string $uangDiterimaRaw, int $adminId): array
    {
        // Periksa format dan batas nominal sebelum membuka transaksi.
        $uangDiterima = DecimalMath::parseStrictMoney($uangDiterimaRaw, true, false);
        $audit = new AuditLogger($this->pdo);
        $this->expiryService->releaseExpiredHolds();
        $reservationId = (int) ($this->transactions->findById($transaksiId)['reservation_id'] ?? 0);

        $this->pdo->beginTransaction();
        try {
            if ($reservationId) {
                $this->reservations->findDetailedById($reservationId, true);
            }

            // Periksa peran Admin di basis data.
            $actorRoleStmt = $this->pdo->prepare("SELECT role, status FROM users WHERE id = :id LIMIT 1");
            $actorRoleStmt->execute(['id' => $adminId]);
            $actor = $actorRoleStmt->fetch();
            if (!$actor || $actor['role'] !== 'Admin' || $actor['status'] !== 'Aktif') {
                throw new RuntimeException('Hanya Admin aktif yang berhak mengesahkan pembayaran tunai.');
            }

            $txn = $this->transactions->findById($transaksiId, true);
            if (!$txn) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }
            if ($txn['status'] === 'Lunas' || $this->transactions->findPaidPayment($transaksiId) !== null) {
                throw new RuntimeException('Transaksi ini sudah Lunas.');
            }
            if ($txn['status'] === 'Batal') {
                throw new RuntimeException('Transaksi sudah berstatus Batal dan tidak dapat dibayar.');
            }
            if ($txn['status'] !== 'Pending') {
                throw new RuntimeException('Hanya transaksi berstatus Pending yang dapat diproses.');
            }

            $grandTotal = (string) $txn['grand_total'];
            if (DecimalMath::cmp($uangDiterima, $grandTotal) < 0) {
                $shortfall = DecimalMath::sub($grandTotal, $uangDiterima);
                throw new InvalidArgumentException('Pembayaran ditolak: uang diterima kurang ' . rupiah($shortfall) . '.');
            }

            $kembalian = DecimalMath::sub($uangDiterima, $grandTotal);
            $paymentId = $this->settleTransactionAtomically($txn, 'Cash', null, $uangDiterima, $kembalian, $adminId);
            $audit->log($adminId, 'PEMBAYARAN_CASH', 'transactions', $transaksiId, [
                'nomor_transaksi' => $txn['nomor_transaksi'],
                'nominal' => $grandTotal,
                'uang_diterima' => $uangDiterima,
                'kembalian' => $kembalian,
                'payment_id' => $paymentId,
            ]);

            $invoice = $this->createOrReuseInvoiceInternal($transaksiId);
            $this->pdo->commit();

            return [
                'transaction_id' => $transaksiId,
                'nomor_transaksi' => $txn['nomor_transaksi'],
                'payment_id' => $paymentId,
                'metode' => 'Cash',
                'nominal' => $grandTotal,
                'uang_diterima' => $uangDiterima,
                'kembalian' => $kembalian,
                'invoice' => $invoice,
            ];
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
     * Memulai simulasi pembayaran digital berstatus Pending melalui QRIS, dompet digital, atau
     * transfer.
     *
     * @return array<string, mixed>
     */
    public function initiateDigitalPayment(int $transaksiId, int $userId, string $metode, bool $isAdmin = false): array
    {
        if (!in_array($metode, ['QRIS', 'E-Wallet', 'Transfer'], true)) {
            throw new InvalidArgumentException('Metode pembayaran digital harus QRIS, E-Wallet, atau Transfer.');
        }

        $this->expiryService->releaseExpiredHolds();
        $reservationId = (int) ($this->transactions->findById($transaksiId)['reservation_id'] ?? 0);
        $this->pdo->beginTransaction();
        try {
            $reservation = $reservationId ? $this->reservations->findDetailedById($reservationId, true) : null;

            $txn = $this->transactions->findById($transaksiId, true);
            if (!$txn) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }
            if (!$isAdmin && (int) $txn['user_id'] !== $userId) {
                throw new RuntimeException('Anda tidak memiliki akses ke transaksi ini.');
            }
            if ($txn['status'] === 'Lunas') {
                $paid = $this->transactions->findPaidPayment($transaksiId);
                $this->pdo->commit();
                return ['already_paid' => true, 'payment' => $paid, 'transaction' => $txn];
            }
            if ($txn['status'] !== 'Pending') {
                throw new RuntimeException('Transaksi berstatus ' . $txn['status'] . ' tidak dapat memulai pembayaran.');
            }
            if ($this->paymentDeadlinePassed($txn, $reservation)) {
                throw new RuntimeException('Masa pembayaran sudah berakhir.');
            }

            $latest = $this->transactions->findLatestPayment($transaksiId);
            if ($latest && $latest['status'] === 'Pending' && $latest['metode'] === $metode && !empty($latest['gateway_ref'])
                && DecimalMath::cmp((string) $latest['nominal'], (string) $txn['grand_total']) === 0) {
                $this->pdo->commit();
                return [
                    'already_paid' => false,
                    'payment' => $latest,
                    'transaction' => $txn,
                    'instructions' => $this->gateway->buildInstructions($metode, (string) $latest['gateway_ref'], (string) $txn['grand_total']),
                ];
            }

            $this->transactions->expirePendingPaymentsForTransaction($transaksiId);
            if (($latest['status'] ?? null) === 'Pending') {
                (new AuditLogger($this->pdo))->log($userId, 'PAYMENT_ATTEMPT_DIGANTI', 'payments', (int) $latest['id'], ['transaction_id' => $transaksiId, 'metode_baru' => $metode]);
            }
            $ref = $this->gateway->generateReference($metode);
            $pid = $this->transactions->insertPendingDigitalPayment($transaksiId, $metode, $ref, (string) $txn['grand_total']);
            $payment = $this->transactions->findPaymentByGatewayRef($ref);

            $this->pdo->commit();

            return [
                'already_paid' => false,
                'payment' => $payment ?: ['id' => $pid, 'gateway_ref' => $ref, 'metode' => $metode, 'status' => 'Pending'],
                'transaction' => $txn,
                'instructions' => $this->gateway->buildInstructions($metode, $ref, (string) $txn['grand_total']),
            ];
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
     * Memverifikasi hasil pembayaran digital dan mencegah pemrosesan ulang pesan yang sama.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function prosesCallback(array $payload, string $signature): array
    {
        $gatewayRef = trim((string) ($payload['gateway_ref'] ?? ''));
        $nominalRaw = (string) ($payload['nominal'] ?? '');
        $statusIn = trim((string) ($payload['status'] ?? ''));

        $audit = new AuditLogger($this->pdo);

        if ($gatewayRef === '' || $nominalRaw === '' || !in_array($statusIn, ['Paid', 'Failed', 'Expired'], true)) {
            $audit->log(null, 'CALLBACK_INVALID', 'payments', 0, ['reason' => 'Payload tidak lengkap', 'payload' => $payload]);
            throw new InvalidArgumentException('Payload callback pembayaran tidak valid.');
        }

        $nominal = DecimalMath::parseStrictMoney($nominalRaw, false, false);
        if (!$this->gateway->verifySignature($gatewayRef, $nominal, $statusIn, $signature)) {
            $audit->log(null, 'CALLBACK_SIGNATURE_DITOLAK', 'payments', 0, ['gateway_ref' => $gatewayRef, 'status' => $statusIn]);
            throw new RuntimeException('Signature callback tidak valid.');
        }

        $attempt = $this->transactions->findPaymentByGatewayRef($gatewayRef);
        if (!$attempt) {
            $audit->log(null, 'CALLBACK_REF_TIDAK_DITEMUKAN', 'payments', 0, ['gateway_ref' => $gatewayRef]);
            throw new RuntimeException('Referensi pembayaran gateway tidak ditemukan.');
        }
        $txnId = (int) $attempt['transaction_id'];
        $reservationId = (int) ($this->transactions->findById($txnId)['reservation_id'] ?? 0);
        $this->pdo->beginTransaction();
        try {
            // Ikuti urutan penguncian saat perubahan jadwal, yaitu reservasi -> transaksi -> pembayaran.
            $reservation = $reservationId ? $this->reservations->findDetailedById($reservationId, true) : null;
            $txn = $this->transactions->findById($txnId, true);
            $payment = $this->transactions->findPaymentByGatewayRef($gatewayRef, true);
            if (!$txn || !$payment || (int) $payment['transaction_id'] !== $txnId) {
                throw new RuntimeException('Transaksi terkait tidak ditemukan.');
            }

            // Pembayaran Paid tidak boleh diproses ulang atau dikembalikan ke status sebelumnya.
            if ($payment['status'] === 'Paid' && $txn['status'] === 'Lunas'
                && DecimalMath::cmp($nominal, (string) $payment['nominal']) === 0) {
                $audit->log((int) $txn['user_id'], 'CALLBACK_DUPLIKAT_DIABAIKAN', 'payments', (int) $payment['id'], [
                    'gateway_ref' => $gatewayRef,
                    'incoming_status' => $statusIn,
                ]);
                $invoice = $txn['status'] === 'Lunas' ? $this->createOrReuseInvoiceInternal($txnId) : null;
                $this->pdo->commit();
                return ['idempotent' => true, 'status' => 'Paid', 'transaction_id' => $txnId, 'invoice' => $invoice];
            }

            if ($txn['status'] !== 'Pending') {
                throw new RuntimeException('Transaksi berstatus ' . $txn['status'] . ' tidak dapat diproses.');
            }
            $latest = $this->transactions->findLatestPayment($txnId);
            if ($payment['status'] !== 'Pending' || (int) ($latest['id'] ?? 0) !== (int) $payment['id']) {
                $audit->log(null, 'CALLBACK_ATTEMPT_TIDAK_AKTIF', 'payments', (int) $payment['id'], ['status' => $statusIn]);
                $this->pdo->commit();
                throw new RuntimeException('Percobaan pembayaran ini sudah tidak aktif.');
            }
            if (DecimalMath::cmp($nominal, (string) $txn['grand_total']) !== 0
                || DecimalMath::cmp($nominal, (string) $payment['nominal']) !== 0) {
                $this->pdo->rollBack();
                $audit->log(null, 'CALLBACK_NOMINAL_TIDAK_COCOK', 'payments', (int) $payment['id'], [
                    'gateway_ref' => $gatewayRef,
                    'expected' => $txn['grand_total'],
                    'received' => $nominal,
                ]);
                throw new RuntimeException('Nominal callback tidak sesuai total tagihan.');
            }
            $deadlinePassed = $this->paymentDeadlinePassed($txn, $reservation);
            if ($deadlinePassed || $statusIn === 'Expired') {
                $this->expireDigitalTransaction($txn, $reservation, $audit);
                $this->pdo->commit();
                if ($deadlinePassed && $statusIn !== 'Expired') {
                    throw new RuntimeException('Masa pembayaran sudah berakhir.');
                }
                return ['idempotent' => false, 'status' => 'Expired', 'transaction_id' => $txnId];
            }

            if ($statusIn === 'Paid') {
                $this->settleTransactionAtomically($txn, (string) $payment['metode'], (int) $payment['id'], null, '0.00', null);
                $audit->log((int) $txn['user_id'], 'CALLBACK_DIGITAL_PAID', 'payments', (int) $payment['id'], [
                    'gateway_ref' => $gatewayRef,
                    'metode' => $payment['metode'],
                    'nominal' => $nominal,
                ]);
                $invoice = $this->createOrReuseInvoiceInternal($txnId);
                $this->pdo->commit();
                return ['idempotent' => false, 'status' => 'Paid', 'transaction_id' => $txnId, 'invoice' => $invoice];
            }

            $this->transactions->updatePaymentStatus((int) $payment['id'], 'Failed', null);
            $audit->log((int) $txn['user_id'], 'CALLBACK_DIGITAL_FAILED', 'payments', (int) $payment['id'], ['gateway_ref' => $gatewayRef]);
            $this->pdo->commit();
            return ['idempotent' => false, 'status' => 'Failed', 'transaction_id' => $txnId];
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

    private function paymentDeadlinePassed(array $transaction, ?array $reservation): bool
    {
        $now = date('Y-m-d H:i:s');
        return (!empty($transaction['payment_deadline_at']) && $transaction['payment_deadline_at'] <= $now)
            || (!empty($reservation['expires_at']) && $reservation['expires_at'] <= $now);
    }

    private function expireDigitalTransaction(array $txn, ?array $reservation, AuditLogger $audit): void
    {
        $txnId = (int) $txn['id'];
        $userId = (int) $txn['user_id'];
        $this->transactions->updateStatus($txnId, 'Batal');
        $this->transactions->expirePendingPaymentsForTransaction($txnId);
        if (($reservation['status'] ?? null) === 'Menunggu Pembayaran') {
            $reservationId = (int) $reservation['id'];
            $this->reservations->updateStatus($reservationId, 'Kedaluwarsa');
            $this->reservations->changeSlotStatus($reservation, 'Ditahan', 'Tersedia');
            $this->reservations->addHistory($reservationId, 'Menunggu Pembayaran', 'Kedaluwarsa', 'Pembayaran digital kedaluwarsa.', $userId);
        }
        $audit->log($userId, 'CALLBACK_DIGITAL_EXPIRED', 'transactions', $txnId);
    }

    /**
     * Mengambil atau menerbitkan invoice PDF aktif hanya untuk transaksi Lunas.
     *
     * @return array<string, mixed>
     */
    public function terbitkanInvoice(int $transaksiId, int $actorId, bool $isAdmin = false): array
    {
        $txn = $this->transactions->findById($transaksiId);
        if (!$txn) {
            throw new RuntimeException('Transaksi tidak ditemukan.');
        }
        if (!$isAdmin && (int) $txn['user_id'] !== $actorId) {
            throw new RuntimeException('Anda tidak memiliki izin mengakses invoice transaksi ini.');
        }
        if ($txn['status'] !== 'Lunas') {
            throw new RuntimeException('Invoice pelunasan hanya tersedia untuk transaksi berstatus Lunas.');
        }
        return $this->createOrReuseInvoiceInternal($transaksiId);
    }

    /**
     * Memuat rincian untuk halaman transaksi, konfirmasi pesanan, dan invoice.
     *
     * @return ?array<string, mixed>
     */
    public function getTransactionDetail(int $transaksiId): ?array
    {
        $txn = $this->transactions->findById($transaksiId);
        if (!$txn) {
            return null;
        }
        $userStmt = $this->pdo->prepare('SELECT id, nama_lengkap, email, no_telp, username FROM users WHERE id = :id LIMIT 1');
        $userStmt->execute(['id' => (int) $txn['user_id']]);
        $customer = $userStmt->fetch() ?: [];

        $reservation = !empty($txn['reservation_id']) ? $this->reservations->findDetailedById((int) $txn['reservation_id']) : null;
        $items = $this->transactions->listProductItems($transaksiId);
        $rentals = $this->transactions->listRacketRentals($transaksiId);
        $paidPayment = $this->transactions->findPaidPayment($transaksiId);
        $latestPayment = $paidPayment ?: $this->transactions->findLatestPayment($transaksiId);
        $invoice = $this->transactions->findActiveInvoice($transaksiId);
        $invoiceReservation = $reservation;
        if ($invoiceReservation) {
            $snapshot = json_decode((string) ($txn['booking_snapshot'] ?? ''), true);
            if (is_array($snapshot)) {
                $invoiceReservation['slots'] = $snapshot['slots'] ?? [];
                $invoiceReservation['court_name'] = $snapshot['name'] ?? $invoiceReservation['court_name'];
                $invoiceReservation['tanggal'] = $snapshot['date'] ?? $invoiceReservation['tanggal'];
                $invoiceReservation['jam_mulai'] = $snapshot['start'] ?? $invoiceReservation['jam_mulai'];
                $invoiceReservation['jam_selesai'] = $snapshot['end'] ?? $invoiceReservation['jam_selesai'];
            }
            $invoiceReservation['total_lapangan'] = $this->transactions->bookingCharge($txn);
        }

        return [
            'transaction' => $txn,
            'customer' => $customer,
            'reservation' => $reservation,
            'invoice_reservation' => $invoiceReservation,
            'items' => $items,
            'rentals' => $rentals,
            'payment' => $latestPayment,
            'paid_payment' => $paidPayment,
            'invoice' => $invoice,
        ];
    }

    /**
     * Menyelesaikan pembayaran tunai atau digital dalam satu transaksi InnoDB. Sistem memeriksa stok,
     * menguranginya satu kali, mengonfirmasi reservasi, dan mencatat mutasi.
     *
     * @param array<string, mixed> $txn
     */
    private function settleTransactionAtomically(
        array $txn,
        string $metode,
        ?int $existingPaymentId,
        ?string $uangDiterima,
        string $kembalian,
        ?int $adminId
    ): int {
        $txnId = (int) $txn['id'];
        $actorId = $adminId ?? (int) $txn['user_id'];
        if ($this->paymentDeadlinePassed($txn, null)) {
            throw new RuntimeException('Masa pembayaran sudah berakhir.');
        }

        // 1. Periksa kembali reservasi terkait jika ada.
        if (!empty($txn['reservation_id'])) {
            $resId = (int) $txn['reservation_id'];
            $res = $this->reservations->findDetailedById($resId, true);
            if (!$res) {
                throw new RuntimeException('Reservasi terkait transaksi tidak ditemukan.');
            }
            if ($res['status'] !== 'Menunggu Pembayaran') {
                throw new RuntimeException("Reservasi sudah berstatus {$res['status']} dan tidak dapat dikonfirmasi.");
            }
            $slot = $this->schedules->findScheduleWithCourt((int) $res['schedule_id'], true);
            if (!$slot || $slot['status_slot'] !== 'Ditahan' || $this->paymentDeadlinePassed($txn, $res)) {
                throw new RuntimeException('Slot sudah tidak ditahan atau masa pembayaran sudah berakhir.');
            }
            foreach (($res['slots'] ?: [$slot]) as $part) {
                $part['id'] = $part['schedule_id'] ?? $part['id'];
                $this->schedules->assertFreeInterval($part);
            }
            $this->reservations->updateStatus($resId, 'Confirmed');
            $this->reservations->changeSlotStatus($res, 'Ditahan', 'Terpesan');
            $this->reservations->addHistory($resId, 'Menunggu Pembayaran', 'Confirmed', "Pelunasan diterima ({$metode}).", $actorId);
        }

        // 2. Periksa dan kurangi stok produk satu kali.
        $items = $this->transactions->listProductItems($txnId);
        foreach ($items as $it) {
            $prod = $this->inventory->findProductById((int) $it['product_id'], true);
            $qty = (int) $it['qty'];
            if (!$prod || $prod['status'] !== 'Aktif' || (int) $prod['stok'] < $qty) {
                $avail = $prod ? (int) $prod['stok'] : 0;
                throw new RuntimeException("Pelunasan ditolak: stok {$it['nama_item']} tidak mencukupi (tersisa {$avail}).");
            }
            $newStock = (int) $prod['stok'] - $qty;
            $this->inventory->updateProductStock((int) $prod['id'], $newStock);
            $this->inventory->recordMovement($txnId, 'Produk', (int) $prod['id'], null, 'Keluar', $qty, "Penjualan transaksi {$txn['nomor_transaksi']}", $actorId);
        }

        // 3. Periksa dan kurangi stok raket satu kali.
        $rentals = $this->transactions->listRacketRentals($txnId);
        foreach ($rentals as $rn) {
            $rkt = $this->inventory->findRacketById((int) $rn['racket_id'], true);
            $qty = (int) $rn['qty'];
            if (!$rkt || $rkt['status'] !== 'Aktif' || (int) $rkt['stok'] < $qty) {
                $avail = $rkt ? (int) $rkt['stok'] : 0;
                throw new RuntimeException("Pelunasan ditolak: stok {$rn['racket_name']} tidak mencukupi (tersisa {$avail}).");
            }
            $newStock = (int) $rkt['stok'] - $qty;
            $this->inventory->updateRacketStock((int) $rkt['id'], $newStock);
            $this->inventory->recordMovement($txnId, 'Raket', null, (int) $rkt['id'], 'Keluar', $qty, "Sewa raket transaksi {$txn['nomor_transaksi']}", $actorId);
        }

        // 4. Catat pembayaran Paid dan transaksi Lunas.
        $nowStr = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        if ($metode === 'Cash') {
            $paymentId = $this->transactions->insertCashPayment($txnId, (string) $txn['grand_total'], (string) $uangDiterima, $kembalian, (int) $adminId);
        } else {
            $paymentId = (int) $existingPaymentId;
            $this->transactions->updatePaymentStatus($paymentId, 'Paid', $nowStr);
        }

        $this->transactions->updateStatus($txnId, 'Lunas');
        $this->transactions->expirePendingPaymentsForTransaction($txnId);
        return $paymentId;
    }

    /** @return array<string, mixed> */
    private function createOrReuseInvoiceInternal(int $transaksiId): array
    {
        $existing = $this->transactions->findActiveInvoice($transaksiId);
        $detail = $this->getTransactionDetail($transaksiId);
        if (!$detail) {
            throw new RuntimeException('Detail transaksi tidak ditemukan.');
        }

        if ($existing) {
            $abs = $this->pdfGenerator->resolveAbsolutePath((string) $existing['file_path']);
            if (!is_file($abs)) {
                $this->pdfGenerator->generateInvoicePdf((string) $existing['nomor_invoice'], $detail);
            }
            return $existing;
        }

        $nomorInvoice = 'INV-SB-' . date('Ymd') . '-' . str_pad((string) $transaksiId, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(2)));
        $relPath = $this->pdfGenerator->generateInvoicePdf($nomorInvoice, $detail, true);
        try {
            $invId = $this->transactions->insertInvoice($transaksiId, $nomorInvoice, $relPath);
        } catch (\PDOException $e) {
            // Hanya bersihkan PDF baru setelah memastikan tidak ada pemiliknya.
            $owner = $this->pdo->prepare('SELECT id FROM invoices WHERE file_path=? LIMIT 1');
            $owner->execute([$relPath]);
            if (!$owner->fetchColumn() && !str_starts_with((string) $e->getCode(), '08')) {
                unlink($this->pdfGenerator->resolveAbsolutePath($relPath));
            }
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new \RuntimeException('Pesanan sedang diproses. Periksa status terbaru sebelum mencoba lagi.', 0, $e);
            }
            throw $e;
        }
        return $this->transactions->findActiveInvoice($transaksiId) ?? [
            'id' => $invId,
            'transaction_id' => $transaksiId,
            'nomor_invoice' => $nomorInvoice,
            'file_path' => $relPath,
            'is_active' => 1,
            'generated_at' => date('Y-m-d H:i:s'),
        ];
    }
}
