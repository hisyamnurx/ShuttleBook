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
                if ($reqRes['transaction_status'] === 'Pending') {
                    $id = (int) $reqRes['transaction_id'];
                    if (($_GET['edit'] ?? '') !== '1') {
                        View::redirect('/pembayaran?id=' . $id);
                        return;
                    }
                    $detail = $this->transaksi->getTransactionDetail($id);
                    if (($this->cart->getProducts() || $this->cart->getRackets()) && $this->cart->getReservationId() !== (int) $reqRes['id']) {
                        $this->session->flash('error', 'Selesaikan atau kosongkan keranjang lain sebelum mengubah tagihan.');
                        View::redirect('/keranjang');
                        return;
                    }
                    try {
                        $this->cart->clear();
                        foreach ($detail['items'] as $item) {
                            $this->cart->setProductQty((int) $item['product_id'], (int) $item['qty']);
                        }
                        foreach ($detail['rentals'] as $item) {
                            $this->cart->setRacketQty((int) $item['racket_id'], (int) $item['qty']);
                        }
                    } catch (\Throwable $e) {
                        $this->cart->clear();
                        $this->session->flash('error', 'Stok berubah. Pilih kembali item tambahan.');
                    }
                    $_SESSION['edit_pending'] = $id;
                }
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
        $pending = ($activeRes['transaction_status'] ?? '') === 'Pending' ? (int) $activeRes['transaction_id'] : null;
        if ($pending && ($_SESSION['edit_pending'] ?? null) !== $pending) {
            View::redirect('/pembayaran?id=' . $pending);
            return;
        }
        $key = bin2hex(random_bytes(16));
        $_SESSION['checkout_quote'] = [$key, $user->getId(), $activeResId, $this->cart->getProducts(), $this->cart->getRackets(), $pending, $summary['grand_total']];
        $this->view->render('public/checkout', array_merge(
            ['checkoutKey' => $key],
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
        $checkoutKey = (string) ($post['checkout_key'] ?? '');
        $quote = $_SESSION['checkout_quote'] ?? [];
        if ($checkoutKey !== '' && ($_SESSION['last_checkout'][0] ?? null) === $checkoutKey && $_SESSION['last_checkout'][1] === $user->getId()) {
            View::redirect('/pembayaran?id=' . $_SESSION['last_checkout'][2]);
            return;
        }
        try {
            if (array_slice($quote, 0, 5) !== [$checkoutKey, $user->getId(), $this->cart->getReservationId(), $this->cart->getProducts(), $this->cart->getRackets()]) {
                throw new \RuntimeException('Keranjang berubah. Periksa kembali rincian checkout.');
            }
            $txn = $this->transaksi->checkout(
                $user->getId(),
                $this->cart->getReservationId(),
                $this->cart->getProducts(),
                $this->cart->getRackets(),
                $checkoutKey, $quote[5], (string) $quote[6]
            );
            $_SESSION['last_checkout'] = [$checkoutKey, $user->getId(), (int) $txn['id']];
            unset($_SESSION['checkout_quote'], $_SESSION['edit_pending']);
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
