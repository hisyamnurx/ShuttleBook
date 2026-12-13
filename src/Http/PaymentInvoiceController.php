<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\{AuthService, CartService, ExpiryService, TransaksiService};
use ShuttleBook\Domain\Role;
use ShuttleBook\Infrastructure\{CsrfToken, PaymentGatewayMock, PdfInvoiceGenerator, SessionManager};

final class PaymentInvoiceController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly TransaksiService $transaksi,
        private readonly ExpiryService $expiry,
        private readonly PaymentGatewayMock $gateway,
        private readonly PdfInvoiceGenerator $pdfGenerator,
        private readonly CartService $cart
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function paymentPage(): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $txnId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
        $detail = $txnId > 0 ? $this->transaksi->getTransactionDetail($txnId) : null;
        if (!$detail || ($user->getRole() !== Role::ADMIN && (int) $detail['transaction']['user_id'] !== $user->getId())) {
            $this->session->flash('error', 'Transaksi tidak ditemukan atau akses ditolak.');
            View::redirect('/riwayat');
            return;
        }

        $txn = $detail['transaction'];
        $payment = $detail['payment'];
        $instructions = null;
        $mode = (string) ($_GET['mode'] ?? '');

        if ($txn['status'] === 'Pending' && $mode !== 'cash') {
            if ($payment && in_array($payment['metode'], ['QRIS', 'E-Wallet', 'Transfer'], true) && $payment['status'] === 'Pending' && !empty($payment['gateway_ref'])) {
                $instructions = $this->gateway->buildInstructions((string) $payment['metode'], (string) $payment['gateway_ref'], (string) $txn['grand_total']);
            } elseif (!$payment) {
                $init = $this->transaksi->initiateDigitalPayment($txnId, $user->getId(), 'QRIS', $user->getRole() === Role::ADMIN);
                $payment = $init['payment'] ?? null;
                $instructions = $init['instructions'] ?? null;
                $detail['payment'] = $payment;
            }
        }

        $this->view->render('public/payment', array_merge(
            $this->sharedPublicData("Pembayaran {$txn['nomor_transaksi']} | ShuttleBook", 'riwayat', $this->cart->getTotalBadgeCount()),
            [
                'detail' => $detail,
                'instructions' => $instructions,
                'mode' => $mode,
            ]
        ));
    }

    public function switchMethod(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $txnId = isset($post['transaction_id']) && ctype_digit((string) $post['transaction_id']) ? (int) $post['transaction_id'] : 0;
        $metode = (string) ($post['metode'] ?? 'QRIS');

        try {
            $this->transaksi->initiateDigitalPayment($txnId, $user->getId(), $metode, $user->getRole() === Role::ADMIN);
            $this->session->flash('info', "Instruksi pembayaran {$metode} siap.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/pembayaran?id=' . $txnId);
    }

    /**
     * Tombol simulasi menandatangani data dengan kunci HMAC server lalu menjalankan alur verifikasi
     * pembayaran.
     */
    public function simulateCallback(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $txnId = isset($post['transaction_id']) && ctype_digit((string) $post['transaction_id']) ? (int) $post['transaction_id'] : 0;
        $gatewayRef = trim((string) ($post['gateway_ref'] ?? ''));
        $simAction = (string) ($post['sim_status'] ?? 'Paid');

        $detail = $txnId > 0 ? $this->transaksi->getTransactionDetail($txnId) : null;
        if (!$detail || ($user->getRole() !== Role::ADMIN && (int) $detail['transaction']['user_id'] !== $user->getId())) {
            $this->session->flash('error', 'Transaksi tidak valid.');
            View::redirect('/riwayat');
            return;
        }

        $payment = $detail['payment'];
        if ($gatewayRef === '' || ($payment['gateway_ref'] ?? null) !== $gatewayRef) {
            $this->session->flash('warning', 'Instruksi pembayaran sudah berganti. Gunakan instruksi terbaru.');
            View::redirect('/pembayaran?id=' . $txnId);
            return;
        }
        $nominal = (string) $payment['nominal'];

        // Uji penolakan tanda tangan yang tidak sah hanya jika diminta.
        if ($simAction === 'InvalidSignature') {
            try {
                $this->transaksi->prosesCallback([
                    'gateway_ref' => $gatewayRef,
                    'nominal' => $nominal,
                    'status' => 'Paid',
                ], 'invalid-signature-demo');
            } catch (\Throwable $e) {
                $this->session->flash('warning', 'Simulasi callback tidak sah berhasil ditolak sistem: ' . $e->getMessage());
            }
            View::redirect('/pembayaran?id=' . $txnId);
            return;
        }

        $targetStatus = in_array($simAction, ['Paid', 'Failed', 'Expired'], true) ? $simAction : 'Paid';
        $sig = $this->gateway->signPayload($gatewayRef, $nominal, $targetStatus);

        try {
            $res = $this->transaksi->prosesCallback([
                'gateway_ref' => $gatewayRef,
                'nominal' => $nominal,
                'status' => $targetStatus,
            ], $sig);

            if ($targetStatus === 'Paid') {
                if (!empty($res['idempotent'])) {
                    $this->session->flash('info', 'Callback duplikat diterima: transaksi sudah Lunas, tidak terjadi pembayaran atau pengurangan stok ganda.');
                } else {
                    $this->session->flash('success', 'Pembayaran berhasil diverifikasi! Transaksi Lunas dan invoice PDF telah diterbitkan.');
                }
            } elseif ($targetStatus === 'Failed') {
                $this->session->flash('warning', 'Simulasi pembayaran Gagal tercatat. Slot masih ditahan selama masa berlaku belum habis.');
            } else {
                $this->session->flash('error', 'Pembayaran Kedaluwarsa. Transaksi dibatalkan dan slot dilepaskan.');
            }
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/pembayaran?id=' . $txnId);
    }

    public function apiWebhook(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        $payload = is_array($json) ? $json : $_POST;
        $sig = (string) ($_SERVER['HTTP_X_SHUTTLEBOOK_SIGNATURE'] ?? ($payload['signature'] ?? ''));

        try {
            $result = $this->transaksi->prosesCallback($payload, $sig);
            View::json(['ok' => true, 'result' => $result]);
        } catch (\Throwable $e) {
            View::json(['ok' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function invoiceView(): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $txnId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
        try {
            $invoice = $this->transaksi->terbitkanInvoice($txnId, $user->getId(), $user->getRole() === Role::ADMIN);
            $detail = $this->transaksi->getTransactionDetail($txnId);
            $this->view->render('public/invoice', array_merge(
                $this->sharedPublicData("Invoice {$invoice['nomor_invoice']} | ShuttleBook", 'riwayat', $this->cart->getTotalBadgeCount()),
                ['invoice' => $invoice, 'detail' => $detail]
            ));
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/riwayat');
        }
    }

    public function invoicePdf(): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $txnId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
        try {
            $invoice = $this->transaksi->terbitkanInvoice($txnId, $user->getId(), $user->getRole() === Role::ADMIN);
            $abs = $this->pdfGenerator->resolveAbsolutePath((string) $invoice['file_path']);
            if (!is_file($abs)) {
                throw new \RuntimeException('File PDF invoice tidak ditemukan di penyimpanan.');
            }
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . basename($abs) . '"');
            header('Content-Length: ' . filesize($abs));
            readfile($abs);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/riwayat');
        }
    }
}
