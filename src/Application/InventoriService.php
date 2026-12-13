<?php
declare(strict_types=1);

namespace ShuttleBook\Application;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use ShuttleBook\Infrastructure\{AuditLogger, DecimalMath};
use ShuttleBook\Repository\InventoryRepository;

/**
 * Mengelola inventori, penyesuaian stok, dan pengembalian raket oleh Admin tanpa mencatat
 * pengembalian dua kali.
 */
final class InventoriService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InventoryRepository $inventory
    ) {}

    public function saveProduct(?int $id, array $input, int $adminId): int
    {
        $kode = strtoupper(trim((string) ($input['kode'] ?? '')));
        $nama = trim((string) ($input['nama'] ?? ''));
        $satuan = trim((string) ($input['satuan'] ?? ''));
        $harga = DecimalMath::parseStrictMoney((string) ($input['harga'] ?? ''), true, false);
        $stockmin = filter_var($input['stockmin'] ?? 0, FILTER_VALIDATE_INT);
        $status = $input['status'] ?? 'Aktif';
        if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
            throw new InvalidArgumentException('Pilih status Aktif atau Nonaktif.');
        }

        if ($kode === '' || !preg_match('/^[A-Z0-9\-]{3,30}$/', $kode)) {
            throw new InvalidArgumentException('Kode produk harus 3-30 karakter huruf kapital/angka/tanda hubung.');
        }
        if ($nama === '' || mb_strlen($nama) > 100) {
            throw new InvalidArgumentException('Nama produk wajib diisi (maks. 100 karakter).');
        }
        if ($satuan === '' || mb_strlen($satuan) > 20) {
            throw new InvalidArgumentException('Satuan produk wajib diisi (maks. 20 karakter).');
        }
        if ($stockmin === false || $stockmin < 0) {
            throw new InvalidArgumentException('Stok minimum tidak boleh negatif.');
        }
        if ($this->inventory->existsProductKode($kode, $id)) {
            throw new InvalidArgumentException("Kode produk {$kode} sudah digunakan.");
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            if ($id === null || $id <= 0) {
                $stokAwal = filter_var($input['stok'] ?? 0, FILTER_VALIDATE_INT);
                if ($stokAwal === false || $stokAwal < 0) {
                    throw new InvalidArgumentException('Stok awal produk tidak boleh negatif.');
                }
                $newId = $this->inventory->createProduct($kode, $nama, $satuan, $harga, $stockmin, $stokAwal, $status);
                if ($stokAwal > 0) {
                    $this->inventory->recordMovement(null, 'Produk', $newId, null, 'Masuk', $stokAwal, 'Stok awal produk baru', $adminId);
                }
                $audit->log($adminId, 'TAMBAH_PRODUK', 'products', $newId, ['kode' => $kode, 'nama' => $nama, 'stok' => $stokAwal]);
                $this->pdo->commit();
                return $newId;
            }

            $existing = $this->inventory->findProductById($id, true);
            if (!$existing) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }
            $this->inventory->updateProduct($id, $kode, $nama, $satuan, $harga, $stockmin, $status);
            $audit->log($adminId, 'UBAH_PRODUK', 'products', $id, ['kode' => $kode, 'nama' => $nama, 'harga' => $harga, 'status' => $status]);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function saveRacket(?int $id, array $input, int $adminId): int
    {
        $kode = strtoupper(trim((string) ($input['kode'] ?? '')));
        $nama = trim((string) ($input['nama'] ?? ''));
        $hargaSewa = DecimalMath::parseStrictMoney((string) ($input['harga_sewa'] ?? ''), true, false);
        $status = $input['status'] ?? 'Aktif';
        if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
            throw new InvalidArgumentException('Pilih status Aktif atau Nonaktif.');
        }

        if ($kode === '' || !preg_match('/^[A-Z0-9\-]{3,30}$/', $kode)) {
            throw new InvalidArgumentException('Kode raket harus 3-30 karakter huruf kapital/angka/tanda hubung.');
        }
        if ($nama === '' || mb_strlen($nama) > 100) {
            throw new InvalidArgumentException('Nama raket wajib diisi (maks. 100 karakter).');
        }
        if ($this->inventory->existsRacketKode($kode, $id)) {
            throw new InvalidArgumentException("Kode raket {$kode} sudah digunakan.");
        }

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            if ($id === null || $id <= 0) {
                $stokAwal = filter_var($input['stok'] ?? 0, FILTER_VALIDATE_INT);
                if ($stokAwal === false || $stokAwal < 0) {
                    throw new InvalidArgumentException('Stok awal raket tidak boleh negatif.');
                }
                $newId = $this->inventory->createRacket($kode, $nama, $hargaSewa, $stokAwal, $status);
                if ($stokAwal > 0) {
                    $this->inventory->recordMovement(null, 'Raket', null, $newId, 'Masuk', $stokAwal, 'Stok awal raket baru', $adminId);
                }
                $audit->log($adminId, 'TAMBAH_RAKET', 'rackets', $newId, ['kode' => $kode, 'nama' => $nama, 'stok' => $stokAwal]);
                $this->pdo->commit();
                return $newId;
            }

            $existing = $this->inventory->findRacketById($id, true);
            if (!$existing) {
                throw new RuntimeException('Raket tidak ditemukan.');
            }
            $this->inventory->updateRacket($id, $kode, $nama, $hargaSewa, $status);
            $audit->log($adminId, 'UBAH_RAKET', 'rackets', $id, ['kode' => $kode, 'nama' => $nama, 'harga_sewa' => $hargaSewa, 'status' => $status]);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Menyesuaikan stok produk atau raket dalam satu transaksi dan menjaga agar stok tidak negatif.
     */
    public function adjustStock(string $itemType, int $itemId, string $jenis, mixed $rawQty, string $catatan, int $adminId): int
    {
        if (!in_array($itemType, ['Produk', 'Raket'], true)) {
            throw new InvalidArgumentException('Jenis item inventori harus Produk atau Raket.');
        }
        if (!in_array($jenis, ['Masuk', 'Keluar'], true)) {
            throw new InvalidArgumentException('Jenis mutasi harus Masuk atau Keluar.');
        }
        $qtyStr = trim((string) $rawQty);
        if ($qtyStr === '' || !ctype_digit($qtyStr) || (int) $qtyStr <= 0) {
            throw new InvalidArgumentException('Jumlah mutasi stok harus berupa bilangan bulat positif (> 0).');
        }
        $qty = (int) $qtyStr;
        $note = trim($catatan) !== '' ? trim($catatan) : "Penyesuaian stok {$jenis} oleh Admin";

        $audit = new AuditLogger($this->pdo);
        $this->pdo->beginTransaction();
        try {
            if ($itemType === 'Produk') {
                $row = $this->inventory->findProductById($itemId, true);
                if (!$row) {
                    throw new RuntimeException('Produk tidak ditemukan.');
                }
                $current = (int) $row['stok'];
                $next = $jenis === 'Masuk' ? ($current + $qty) : ($current - $qty);
                if ($next < 0) {
                    throw new InvalidArgumentException("Penyesuaian ditolak: stok tidak boleh menjadi negatif (stok saat ini {$current}).");
                }
                $this->inventory->updateProductStock($itemId, $next);
                $this->inventory->recordMovement(null, 'Produk', $itemId, null, $jenis, $qty, $note, $adminId);
                $audit->log($adminId, 'MUTASI_STOK_PRODUK', 'products', $itemId, ['jenis' => $jenis, 'qty' => $qty, 'sebelum' => $current, 'sesudah' => $next]);
            } else {
                $row = $this->inventory->findRacketById($itemId, true);
                if (!$row) {
                    throw new RuntimeException('Raket tidak ditemukan.');
                }
                $current = (int) $row['stok'];
                $next = $jenis === 'Masuk' ? ($current + $qty) : ($current - $qty);
                if ($next < 0) {
                    throw new InvalidArgumentException("Penyesuaian ditolak: stok raket tidak boleh menjadi negatif (stok saat ini {$current}).");
                }
                $this->inventory->updateRacketStock($itemId, $next);
                $this->inventory->recordMovement(null, 'Raket', null, $itemId, $jenis, $qty, $note, $adminId);
                $audit->log($adminId, 'MUTASI_STOK_RAKET', 'rackets', $itemId, ['jenis' => $jenis, 'qty' => $qty, 'sebelum' => $current, 'sesudah' => $next]);
            }
            $this->pdo->commit();
            return $next;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mencatat jumlah raket yang dikembalikan satu kali untuk setiap tindakan.
     */
    public function kembalikanRaket(int $sewaId, mixed $rawQty, int $adminId, ?string $actionKey = null): void
    {
        $qtyStr = trim((string) $rawQty);
        if ($qtyStr === '' || !ctype_digit($qtyStr) || (int) $qtyStr <= 0) {
            throw new InvalidArgumentException('Jumlah raket dikembalikan harus bilangan bulat positif.');
        }
        $qty = (int) $qtyStr;
        $key = $actionKey && strlen($actionKey) === 32 ? $actionKey : bin2hex(random_bytes(16));
        $audit = new AuditLogger($this->pdo);

        $this->pdo->beginTransaction();
        try {
            $rental = $this->inventory->findRentalById($sewaId, true);
            if (!$rental) {
                throw new RuntimeException('Data penyewaan raket tidak ditemukan.');
            }
            if ($rental['transaction_status'] !== 'Lunas') {
                throw new RuntimeException('Pengembalian hanya berlaku untuk penyewaan pada transaksi Lunas.');
            }

            $remaining = (int) $rental['qty'] - (int) $rental['qty_dikembalikan'];
            if ($remaining <= 0) {
                throw new RuntimeException('Seluruh unit raket pada penyewaan ini sudah dikembalikan.');
            }
            if ($qty > $remaining) {
                throw new InvalidArgumentException("Jumlah melebihi sisa yang belum dikembalikan ({$remaining} unit).");
            }

            // Kunci idempotensi mencegah stok bertambah dua kali ketika formulir dikirim ulang.
            if (!$this->inventory->tryInsertReturnAction($key, $sewaId)) {
                $this->pdo->commit();
                return;
            }

            $racket = $this->inventory->findRacketById((int) $rental['racket_id'], true);
            if (!$racket) {
                throw new RuntimeException('Data master raket tidak ditemukan.');
            }

            $newReturned = (int) $rental['qty_dikembalikan'] + $qty;
            $this->inventory->updateRentalReturned($sewaId, $newReturned);

            $newStock = (int) $racket['stok'] + $qty;
            $this->inventory->updateRacketStock((int) $racket['id'], $newStock);
            $this->inventory->recordMovement(
                (int) $rental['transaction_id'],
                'Raket',
                null,
                (int) $racket['id'],
                'Masuk',
                $qty,
                "Pengembalian sewa raket ({$rental['nomor_transaksi']})",
                $adminId
            );
            $audit->log($adminId, 'PENGEMBALIAN_RAKET', 'racket_rentals', $sewaId, [
                'racket_id' => $racket['id'],
                'qty_kembali' => $qty,
                'total_dikembalikan' => $newReturned,
                'stok_baru' => $newStock,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
