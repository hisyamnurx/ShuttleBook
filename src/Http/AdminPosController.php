<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use PDO;
use ShuttleBook\Application\{AuthService, CartService, ExpiryService, TransaksiService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{InventoryRepository, TransactionRepository};

final class AdminPosController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly PDO $pdo,
        private readonly TransactionRepository $transactions,
        private readonly InventoryRepository $inventory,
        private readonly TransaksiService $transaksi,
        private readonly ExpiryService $expiry
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function index(): void
    {
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $tab = trim((string) ($_GET['tab'] ?? 'bayar'));
        $search = trim((string) ($_GET['q'] ?? ''));
        $selectedTxnId = isset($_GET['trx_id']) && ctype_digit((string) $_GET['trx_id']) ? (int) $_GET['trx_id'] : 0;

        $pendingList = $this->transactions->listTransactions(null, $search, 'Pending', '', '', 50);
        if ($selectedTxnId === 0 && isset($pendingList[0]['id'])) {
            $selectedTxnId = (int) $pendingList[0]['id'];
        }
        $selectedDetail = $selectedTxnId > 0 ? $this->transaksi->getTransactionDetail($selectedTxnId) : null;
        $recentPaid = $this->transactions->listTransactions(null, '', 'Lunas', '', '', 50);

        // Pisahkan keranjang kasir Admin untuk pembelian langsung di tempat.
        if (!isset($_SESSION['sb_admin_pos_cart']) || !is_array($_SESSION['sb_admin_pos_cart'])) {
            $_SESSION['sb_admin_pos_cart'] = ['reservation_id' => null, 'products' => [], 'rackets' => []];
        }
        $posCart = new CartService($this->inventory, $_SESSION['sb_admin_pos_cart']);
        $posSummary = $posCart->buildSummary(null);

        $users = $this->pdo->query("SELECT id, nama_lengkap, username FROM users WHERE status = 'Aktif' ORDER BY role DESC, id ASC")->fetchAll();
        $pendingCount = count($pendingList);

        $this->view->render('admin/cashier_pos', array_merge(
            $this->sharedAdminData($admin, 'Kasir & POS Tunai | ShuttleBook', 'kasir', $pendingCount),
            [
                'tab' => $tab,
                'search' => $search,
                'pendingList' => $pendingList,
                'selectedDetail' => $selectedDetail,
                'recentPaid' => $recentPaid,
                'products' => $this->inventory->listProducts(true),
                'posSummary' => $posSummary,
                'users' => $users,
            ]
        ), 'layouts/admin');
    }

    public function payPendingCash(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }

        $txnId = isset($post['transaction_id']) && ctype_digit((string) $post['transaction_id']) ? (int) $post['transaction_id'] : 0;
        $uangDiterima = (string) ($post['uang_diterima'] ?? '');

        try {
            $res = $this->transaksi->bayarCash($txnId, $uangDiterima, $admin->getId());
            $this->session->flash(
                'success',
                "Pembayaran tunai {$res['nomor_transaksi']} Lunas! Kembalian: " . rupiah($res['kembalian']) . '.'
            );
            View::redirect('/admin/kasir?trx_id=' . $txnId);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/admin/kasir?trx_id=' . $txnId);
        }
    }

    public function adminPosAdd(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        if (!isset($_SESSION['sb_admin_pos_cart']) || !is_array($_SESSION['sb_admin_pos_cart'])) {
            $_SESSION['sb_admin_pos_cart'] = ['reservation_id' => null, 'products' => [], 'rackets' => []];
        }
        $posCart = new CartService($this->inventory, $_SESSION['sb_admin_pos_cart']);

        $action = (string) ($post['pos_action'] ?? 'add');
        try {
            if ($action === 'clear') {
                $posCart->clear();
                $this->session->flash('info', 'Keranjang POS kasir dikosongkan.');
            } elseif ($action === 'remove') {
                $posCart->removeProduct((int) ($post['product_id'] ?? 0));
            } else {
                $kode = isset($post['kode']) ? (string) $post['kode'] : null;
                $pid = isset($post['product_id']) && ctype_digit((string) $post['product_id']) ? (int) $post['product_id'] : null;
                $added = $posCart->addProductByCodeOrId($kode, $pid, $post['qty'] ?? '', false);
                $this->session->flash('success', "{$added['product']['nama']} ditambahkan ({$added['qty']}).");
            }
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/kasir?tab=pos');
    }

    public function walkInPosSale(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        if (!isset($_SESSION['sb_admin_pos_cart']) || !is_array($_SESSION['sb_admin_pos_cart'])) {
            $_SESSION['sb_admin_pos_cart'] = ['reservation_id' => null, 'products' => [], 'rackets' => []];
        }
        $posCart = new CartService($this->inventory, $_SESSION['sb_admin_pos_cart']);

        $customerId = isset($post['customer_id']) && ctype_digit((string) $post['customer_id'])
            ? (int) $post['customer_id']
            : $admin->getId();
        $uangDiterima = (string) ($post['uang_diterima'] ?? '');

        try {
            if ($posCart->getProducts() === []) {
                throw new \InvalidArgumentException('Tambahkan minimal satu produk ke daftar POS terlebih dahulu.');
            }
            $txn = $this->transaksi->checkout($customerId, null, $posCart->getProducts(), [], bin2hex(random_bytes(16)));
            $paid = $this->transaksi->bayarCash((int) $txn['id'], $uangDiterima, $admin->getId());
            $posCart->clear();
            $this->session->flash(
                'success',
                "Penjualan POS {$paid['nomor_transaksi']} Lunas! Kembalian: " . rupiah($paid['kembalian']) . '.'
            );
            View::redirect('/admin/kasir?trx_id=' . (int) $txn['id']);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/admin/kasir?tab=pos');
        }
    }
}
