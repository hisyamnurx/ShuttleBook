<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use InvalidArgumentException;
use RuntimeException;
use ShuttleBook\Infrastructure\DecimalMath;
use ShuttleBook\Repository\InventoryRepository;

/**
 * Mengelola keranjang sesi untuk reservasi, sewa raket, dan produk POS. Validasi masukan
 * mengikuti Tugas 9 dan memperhitungkan jumlah kumulatif tiap barang.
 */
final class CartService
{
    private array $storage;

    public function __construct(
        private readonly InventoryRepository $inventory,
        ?array &$sessionStorage = null
    ) {
        if ($sessionStorage !== null) {
            $this->storage = &$sessionStorage;
        } else {
            if (!isset($_SESSION['sb_cart']) || !is_array($_SESSION['sb_cart'])) {
                $_SESSION['sb_cart'] = ['reservation_id' => null, 'products' => [], 'rackets' => []];
            }
            $this->storage = &$_SESSION['sb_cart'];
        }
        $this->storage['reservation_id'] ??= null;
        $this->storage['products'] ??= [];
        $this->storage['rackets'] ??= [];
    }

    public function attachReservation(?int $reservationId): void
    {
        $this->storage['reservation_id'] = $reservationId;
    }

    public function getReservationId(): ?int
    {
        return isset($this->storage['reservation_id']) ? (int) $this->storage['reservation_id'] : null;
    }

    /** @return array<int, int> Jumlah barang untuk setiap ID produk. */
    public function getProducts(): array
    {
        return $this->storage['products'];
    }

    /** @return array<int, int> Jumlah sewa untuk setiap ID raket. */
    public function getRackets(): array
    {
        return $this->storage['rackets'];
    }

    public function clear(): void
    {
        $this->storage['reservation_id'] = null;
        $this->storage['products'] = [];
        $this->storage['rackets'] = [];
    }

    public function getTotalBadgeCount(): int
    {
        $cnt = $this->getReservationId() ? 1 : 0;
        $cnt += array_sum($this->storage['products']);
        $cnt += array_sum($this->storage['rackets']);
        return $cnt;
    }

    /**
     * Hanya menerima bilangan bulat positif. Isian kosong, teks, pecahan, nol, dan angka negatif
     * ditolak.
     */
    public function parsePositiveIntQty(mixed $rawQty, string $unitLabel = 'item'): int
    {
        if (is_int($rawQty)) {
            if ($rawQty <= 0) {
                throw new InvalidArgumentException("Jumlah minimal adalah 1 {$unitLabel}.");
            }
            return $rawQty;
        }
        $str = trim((string) ($rawQty ?? ''));
        if ($str === '') {
            throw new InvalidArgumentException('Jumlah item wajib diisi.');
        }
        // Tolak pecahan dengan pemisah titik atau koma, misalnya 1.5 atau 1,5.
        if (preg_match('/^-?\d+[.,]\d+$/', $str)) {
            throw new InvalidArgumentException("Jumlah pecahan tidak diperbolehkan. Masukkan jumlah bilangan bulat utuh (misal 1 atau 2 {$unitLabel}).");
        }
        // Tolak bilangan negatif.
        if (str_starts_with($str, '-') && preg_match('/^-\d+$/', $str)) {
            throw new InvalidArgumentException("Jumlah tidak boleh negatif. Jumlah minimal adalah 1 {$unitLabel}.");
        }
        if (!ctype_digit($str)) {
            throw new InvalidArgumentException('Jumlah harus diisi dengan bilangan bulat positif.');
        }
        $val = (int) $str;
        if ($val < 1) {
            throw new InvalidArgumentException("Jumlah minimal adalah 1 {$unitLabel}.");
        }
        return $val;
    }

    /**
     * Menambahkan produk POS berdasarkan kode atau ID sesuai aturan validasi Tugas 9.
     *
     * @return array{product: array<string, mixed>, qty: int, subtotal: string}
     */
    public function addProductByCodeOrId(?string $kode, ?int $productId, mixed $rawQty, bool $replaceQty = false): array
    {
        $product = null;
        if ($kode !== null) {
            $trimmedCode = trim($kode);
            if ($trimmedCode === '' && ($productId === null || $productId <= 0)) {
                throw new InvalidArgumentException('Masukkan kode produk terlebih dahulu.');
            }
            if ($trimmedCode !== '') {
                $product = $this->inventory->findProductByKode($trimmedCode);
            }
        }
        if (!$product && $productId !== null && $productId > 0) {
            $product = $this->inventory->findProductById($productId);
        }

        if (!$product || $product['status'] !== 'Aktif') {
            throw new RuntimeException('Produk tidak tersedia');
        }

        $unit = (string) ($product['satuan'] ?: 'unit');
        $qty = $this->parsePositiveIntQty($rawQty, $unit);
        $pid = (int) $product['id'];
        $existingQty = (int) ($this->storage['products'][$pid] ?? 0);
        $targetQty = $replaceQty ? $qty : ($existingQty + $qty);
        $stok = (int) $product['stok'];

        if ($stok <= 0) {
            throw new RuntimeException("Stok {$product['nama']} saat ini habis.");
        }
        if ($targetQty > $stok) {
            if ($existingQty > 0 && !$replaceQty) {
                throw new InvalidArgumentException(
                    "Jumlah melebihi stok. Di keranjang sudah ada {$existingQty} {$unit}, sisa stok tersedia {$stok} {$unit}."
                );
            }
            throw new InvalidArgumentException("Jumlah melebihi stok tersedia ({$stok} {$unit}).");
        }

        $this->storage['products'][$pid] = $targetQty;
        return [
            'product' => $product,
            'qty' => $targetQty,
            'subtotal' => DecimalMath::mulQty((string) $product['harga'], $targetQty),
        ];
    }

    /**
     * Memeriksa persediaan sebelum menambahkan sewa raket ke keranjang.
     *
     * @return array{racket: array<string, mixed>, qty: int, subtotal: string}
     */
    public function addRacket(int $racketId, mixed $rawQty, bool $replaceQty = false): array
    {
        if ($racketId <= 0) {
            throw new InvalidArgumentException('Pilih raket terlebih dahulu.');
        }
        $racket = $this->inventory->findRacketById($racketId);
        if (!$racket || $racket['status'] !== 'Aktif') {
            throw new RuntimeException('Raket tidak tersedia.');
        }

        $qty = $this->parsePositiveIntQty($rawQty, 'unit');
        $existingQty = (int) ($this->storage['rackets'][$racketId] ?? 0);
        $targetQty = $replaceQty ? $qty : ($existingQty + $qty);
        $stok = (int) $racket['stok'];

        if ($targetQty > $stok) {
            throw new InvalidArgumentException("Jumlah sewa melebihi stok raket tersedia ({$stok} unit).");
        }

        $this->storage['rackets'][$racketId] = $targetQty;
        return [
            'racket' => $racket,
            'qty' => $targetQty,
            'subtotal' => DecimalMath::mulQty((string) $racket['harga_sewa'], $targetQty),
        ];
    }

    public function setProductQty(int $productId, int $qty): void
    {
        if ($qty <= 0) {
            unset($this->storage['products'][$productId]);
            return;
        }
        $this->addProductByCodeOrId(null, $productId, $qty, true);
    }

    public function setRacketQty(int $racketId, int $qty): void
    {
        if ($qty <= 0) {
            unset($this->storage['rackets'][$racketId]);
            return;
        }
        $this->addRacket($racketId, $qty, true);
    }

    public function removeProduct(int $productId): void
    {
        unset($this->storage['products'][$productId]);
    }

    public function removeRacket(int $racketId): void
    {
        unset($this->storage['rackets'][$racketId]);
    }

    /**
     * Memuat rincian keranjang berdasarkan harga dan stok terbaru serta memberi peringatan jika
     * jumlah perlu disesuaikan.
     *
     * @param ?array<string, mixed> $reservation
     * @return array<string, mixed>
     */
    public function buildSummary(?array $reservation = null): array
    {
        $warnings = [];
        $productItems = [];
        $racketItems = [];
        $courtTotal = '0.00';
        $productTotal = '0.00';
        $racketTotal = '0.00';

        if ($reservation && $reservation['status'] === 'Menunggu Pembayaran') {
            $courtTotal = (string) $reservation['total_lapangan'];
        } else {
            $reservation = null;
        }

        foreach ($this->storage['products'] as $pid => $qty) {
            $p = $this->inventory->findProductById((int) $pid);
            if (!$p || $p['status'] !== 'Aktif' || (int) $p['stok'] <= 0) {
                unset($this->storage['products'][$pid]);
                $warnings[] = 'Sebagian produk tidak lagi tersedia dan telah dikeluarkan dari keranjang.';
                continue;
            }
            $clamped = min((int) $qty, (int) $p['stok']);
            if ($clamped !== (int) $qty) {
                $this->storage['products'][$pid] = $clamped;
                $warnings[] = "Stok {$p['nama']} berubah; jumlah disesuaikan ke {$clamped} {$p['satuan']}.";
            }
            $sub = DecimalMath::mulQty((string) $p['harga'], $clamped);
            $productTotal = DecimalMath::add($productTotal, $sub);
            $productItems[] = [
                'product' => $p,
                'qty' => $clamped,
                'subtotal' => $sub,
            ];
        }

        foreach ($this->storage['rackets'] as $rid => $qty) {
            $r = $this->inventory->findRacketById((int) $rid);
            if (!$r || $r['status'] !== 'Aktif' || (int) $r['stok'] <= 0) {
                unset($this->storage['rackets'][$rid]);
                $warnings[] = 'Sebagian raket tidak lagi tersedia dan telah dikeluarkan dari keranjang.';
                continue;
            }
            $clamped = min((int) $qty, (int) $r['stok']);
            if ($clamped !== (int) $qty) {
                $this->storage['rackets'][$rid] = $clamped;
                $warnings[] = "Stok {$r['nama']} berubah; jumlah disesuaikan ke {$clamped} unit.";
            }
            $sub = DecimalMath::mulQty((string) $r['harga_sewa'], $clamped);
            $racketTotal = DecimalMath::add($racketTotal, $sub);
            $racketItems[] = [
                'racket' => $r,
                'qty' => $clamped,
                'subtotal' => $sub,
            ];
        }

        $grandTotal = DecimalMath::add($courtTotal, DecimalMath::add($productTotal, $racketTotal));

        return [
            'reservation' => $reservation,
            'products' => $productItems,
            'rackets' => $racketItems,
            'court_total' => $courtTotal,
            'product_total' => $productTotal,
            'racket_total' => $racketTotal,
            'grand_total' => $grandTotal,
            'warnings' => $warnings,
            'is_empty' => $reservation === null && $productItems === [] && $racketItems === [],
        ];
    }
}
