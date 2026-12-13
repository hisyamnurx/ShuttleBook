<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\{AuthService, BookingService, CartService, ExpiryService, TransaksiService};
use ShuttleBook\Domain\Role;
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{InventoryRepository, ReservationRepository};

final class CatalogCartController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly InventoryRepository $inventory,
        private readonly ReservationRepository $reservations,
        private readonly CartService $cart,
        private readonly TransaksiService $transaksi,
        private readonly ExpiryService $expiry,
        private readonly BookingService $bookingService
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function catalog(): void
    {
        $this->expiry->releaseExpiredHolds();
        $q = trim((string) ($_GET['q'] ?? ''));
        $products = $this->inventory->listProducts(true, $q);
        $rackets = $this->inventory->listRackets(true, $q);

        $activeResId = $this->cart->getReservationId();
        $activeRes = $activeResId ? $this->reservations->findDetailedById($activeResId) : null;
        $summary = $this->cart->buildSummary($activeRes);

        $this->view->render('public/catalog', array_merge(
            $this->sharedPublicData('Katalog Perlengkapan & POS | ShuttleBook', 'katalog', $this->cart->getTotalBadgeCount()),
            [
                'search' => $q,
                'products' => $products,
                'rackets' => $rackets,
                'summary' => $summary,
            ]
        ));
    }

    public function apiLookupProduct(): void
    {
        $kode = trim((string) ($_GET['kode'] ?? ''));
        if ($kode === '') {
            View::json(['found' => false]);
            return;
        }
        $product = $this->inventory->findProductByKode($kode);
        if (!$product || $product['status'] !== 'Aktif') {
            View::json(['found' => false, 'message' => 'Produk tidak tersedia']);
            return;
        }
        View::json([
            'found' => true,
            'product' => [
                'id' => (int) $product['id'],
                'kode' => $product['kode'],
                'nama' => $product['nama'],
                'satuan' => $product['satuan'],
                'harga' => $product['harga'],
                'stok' => (int) $product['stok'],
            ],
        ]);
    }

    public function cart(): void
    {
        $this->expiry->releaseExpiredHolds();
        $activeResId = $this->cart->getReservationId();
        $activeRes = $activeResId ? $this->reservations->findDetailedById($activeResId) : null;
        if ($activeResId && (!$activeRes || $activeRes['status'] !== 'Menunggu Pembayaran')) {
            $this->cart->attachReservation(null);
            $activeRes = null;
        }

        $summary = $this->cart->buildSummary($activeRes);
        foreach ($summary['warnings'] as $w) {
            $this->session->flash('warning', $w);
        }

        $this->view->render('public/cart', array_merge(
            $this->sharedPublicData('Keranjang Belanja | ShuttleBook', 'keranjang', $this->cart->getTotalBadgeCount()),
            [
                'summary' => $summary,
                'products' => $this->inventory->listProducts(true),
                'rackets' => $this->inventory->listRackets(true),
            ]
        ));
    }

    public function addProduct(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $returnTo = is_string($post['return_to'] ?? null) && str_starts_with($post['return_to'], '/')
            ? $post['return_to']
            : '/katalog';

        try {
            $kode = isset($post['kode']) ? (string) $post['kode'] : null;
            $pid = isset($post['product_id']) && ctype_digit((string) $post['product_id']) ? (int) $post['product_id'] : null;
            $rawQty = $post['qty'] ?? '';
            $added = $this->cart->addProductByCodeOrId($kode, $pid, $rawQty, false);
            $this->session->flash('success', "{$added['product']['nama']} ditambahkan ke keranjang ({$added['qty']} {$added['product']['satuan']}).");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect($returnTo);
    }

    public function addRacket(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $returnTo = is_string($post['return_to'] ?? null) && str_starts_with($post['return_to'], '/')
            ? $post['return_to']
            : '/katalog';

        try {
            $rid = isset($post['racket_id']) && ctype_digit((string) $post['racket_id']) ? (int) $post['racket_id'] : 0;
            $rawQty = $post['qty'] ?? '';
            $added = $this->cart->addRacket($rid, $rawQty, false);
            $this->session->flash('success', "Sewa {$added['racket']['nama']} ditambahkan ke keranjang ({$added['qty']} unit).");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect($returnTo);
    }

    public function updateItem(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $returnTo = is_string($post['return_to'] ?? null) && str_starts_with($post['return_to'], '/')
            ? $post['return_to']
            : '/keranjang';

        $type = (string) ($post['type'] ?? '');
        $id = isset($post['item_id']) && ctype_digit((string) $post['item_id']) ? (int) $post['item_id'] : 0;
        $delta = isset($post['delta']) ? (int) $post['delta'] : 0;

        try {
            if ($type === 'product') {
                $cur = (int) ($this->cart->getProducts()[$id] ?? 0);
                $this->cart->setProductQty($id, $cur + $delta);
            } elseif ($type === 'racket') {
                $cur = (int) ($this->cart->getRackets()[$id] ?? 0);
                $this->cart->setRacketQty($id, $cur + $delta);
            }
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect($returnTo);
    }

    public function removeItem(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $returnTo = is_string($post['return_to'] ?? null) && str_starts_with($post['return_to'], '/')
            ? $post['return_to']
            : '/keranjang';
        $type = (string) ($post['type'] ?? '');
        $id = isset($post['item_id']) && ctype_digit((string) $post['item_id']) ? (int) $post['item_id'] : 0;

        if ($type === 'product') {
            $this->cart->removeProduct($id);
        } elseif ($type === 'racket') {
            $this->cart->removeRacket($id);
        } elseif ($type === 'reservation') {
            $this->cart->attachReservation(null);
        }
        $this->session->flash('info', 'Item dihapus dari keranjang.');
        View::redirect($returnTo);
    }

    public function checkoutPage(): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        // Terima parameter ?reservation_id=X dari riwayat atau halaman pemesanan.
        if (isset($_GET['reservation_id']) && ctype_digit((string) $_GET['reservation_id'])) {
            $reqRes = $this->reservations->findDetailedById((int) $_GET['reservation_id']);
            if ($reqRes && (int) $reqRes['user_id'] === $user->getId() && $reqRes['status'] === 'Menunggu Pembayaran') {
                $this->cart->attachReservation((int) $reqRes['id']);
            }
        }

        $activeResId = $this->cart->getReservationId();
        $activeRes = $activeResId ? $this->reservations->findDetailedById($activeResId) : null;
        if ($activeResId && (!$activeRes || $activeRes['status'] !== 'Menunggu Pembayaran')) {
            $this->cart->attachReservation(null);
            $activeRes = null;
        }

        $summary = $this->cart->buildSummary($activeRes);
        $this->view->render('public/checkout', array_merge(
            $this->sharedPublicData('Checkout | ShuttleBook', 'keranjang', $this->cart->getTotalBadgeCount()),
            [
                'summary' => $summary,
                'rackets' => $this->inventory->listRackets(true),
                'products' => $this->inventory->listProducts(true),
            ]
        ));
    }

    public function processCheckout(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }

        $payChannel = (string) ($post['channel'] ?? 'digital');
        $digitalMetode = (string) ($post['metode_digital'] ?? 'QRIS');
        $checkoutKey = bin2hex(random_bytes(16));

        try {
            $txn = $this->transaksi->checkout(
                $user->getId(),
                $this->cart->getReservationId(),
                $this->cart->getProducts(),
                $this->cart->getRackets(),
                $checkoutKey
            );
            $this->cart->clear();

            if ($payChannel === 'digital') {
                $this->transaksi->initiateDigitalPayment((int) $txn['id'], $user->getId(), $digitalMetode);
                View::redirect('/pembayaran?id=' . (int) $txn['id']);
                return;
            }

            // Transaksi tunai berstatus Pending hingga Admin mengesahkan pembayaran di kasir.
            $this->session->flash('info', "Transaksi {$txn['nomor_transaksi']} tercatat (Pending). Tunjukkan nomor transaksi kepada Admin di kasir.");
            View::redirect('/pembayaran?id=' . (int) $txn['id'] . '&mode=cash');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/checkout');
        }
    }

    /**
     * Membatalkan pesanan aktif, melepas slot yang ditahan jika ada, dan mengosongkan keranjang sesi.
     */
    public function cancelCheckout(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $alasan = trim((string) ($post['alasan'] ?? ''));
        $targetResId = $this->cart->getReservationId();
        if ($targetResId === null && isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id'])) {
            $targetResId = (int) $post['reservation_id'];
        }

        try {
            $cancelledBooking = false;
            if ($targetResId !== null && $targetResId > 0) {
                $res = $this->reservations->findDetailedById($targetResId);
                if ($res && $res['status'] === 'Menunggu Pembayaran') {
                    $this->bookingService->batalkan(
                        $targetResId,
                        $user->getId(),
                        $alasan !== '' ? $alasan : 'Dibatalkan oleh pengguna di halaman checkout',
                        $user->getRole() === Role::ADMIN
                    );
                    $cancelledBooking = true;
                }
            }

            $this->cart->clear();

            if ($cancelledBooking) {
                $this->session->flash('info', 'Pesanan dibatalkan. Slot lapangan telah dilepas kembali ke jadwal.');
                View::redirect('/jadwal');
            } else {
                $this->session->flash('info', 'Pesanan dibatalkan dan keranjang telah dikosongkan.');
                View::redirect('/katalog');
            }
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            View::redirect('/checkout');
        }
    }
}
