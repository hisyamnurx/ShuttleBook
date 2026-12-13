<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use PDO;
use ShuttleBook\Application\{AuthService, InventoriService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\InventoryRepository;

final class AdminInventoryController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly PDO $pdo,
        private readonly InventoryRepository $inventory,
        private readonly InventoriService $inventoriService
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function index(): void
    {
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $tab = trim((string) ($_GET['tab'] ?? 'produk'));
        $search = trim((string) ($_GET['q'] ?? ''));

        $products = $this->inventory->listProducts(false, $search);
        $rackets = $this->inventory->listRackets(false, $search);
        $unreturnedRentals = $this->inventory->listUnreturnedRentals();
        $movements = $this->inventory->listMovements(100);
        $pendingCount = (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();

        $this->view->render('admin/inventory', array_merge(
            $this->sharedAdminData($admin, 'Inventori, Raket & Mutasi Stok | ShuttleBook', 'inventori', $pendingCount),
            [
                'tab' => $tab,
                'search' => $search,
                'products' => $products,
                'rackets' => $rackets,
                'unreturnedRentals' => $unreturnedRentals,
                'movements' => $movements,
            ]
        ), 'layouts/admin');
    }

    public function saveProduct(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $id = isset($post['product_id']) && ctype_digit((string) $post['product_id']) && (int) $post['product_id'] > 0
            ? (int) $post['product_id']
            : null;
        try {
            $this->inventoriService->saveProduct($id, $post, $admin->getId());
            $this->session->flash('success', $id ? 'Data produk berhasil diperbarui.' : 'Produk baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/inventori?tab=produk');
    }

    public function saveRacket(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $id = isset($post['racket_id']) && ctype_digit((string) $post['racket_id']) && (int) $post['racket_id'] > 0
            ? (int) $post['racket_id']
            : null;
        try {
            $this->inventoriService->saveRacket($id, $post, $admin->getId());
            $this->session->flash('success', $id ? 'Data raket berhasil diperbarui.' : 'Raket baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/inventori?tab=raket');
    }

    public function adjustStock(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $itemType = (string) ($post['item_type'] ?? '');
        $itemId = isset($post['item_id']) && ctype_digit((string) $post['item_id']) ? (int) $post['item_id'] : 0;
        $jenis = (string) ($post['jenis'] ?? 'Masuk');
        $qty = $post['qty'] ?? '';
        $catatan = (string) ($post['catatan'] ?? '');

        try {
            $newStock = $this->inventoriService->adjustStock($itemType, $itemId, $jenis, $qty, $catatan, $admin->getId());
            $this->session->flash('success', "Mutasi stok ({$jenis}) tersimpan. Stok terbaru: {$newStock}.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/inventori?tab=' . ($itemType === 'Raket' ? 'raket' : 'produk'));
    }

    public function returnRacket(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $rentalId = isset($post['rental_id']) && ctype_digit((string) $post['rental_id']) ? (int) $post['rental_id'] : 0;
        $qty = $post['qty'] ?? '';
        $actionKey = isset($post['action_key']) ? (string) $post['action_key'] : null;

        try {
            $this->inventoriService->kembalikanRaket($rentalId, $qty, $admin->getId(), $actionKey);
            $this->session->flash('success', 'Pengembalian raket dicatat dan stok berhasil dikembalikan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/inventori?tab=pengembalian');
    }
}
