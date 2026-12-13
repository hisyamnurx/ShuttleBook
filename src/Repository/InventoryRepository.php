<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use DateTimeImmutable;
use PDO;

/**
 * Mengelola produk, raket, penyewaan, pengembalian, dan mutasi inventori.
 */
final class InventoryRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function listProducts(bool $onlyActive = false, string $search = ''): array
    {
        $sql = 'SELECT * FROM products WHERE 1=1';
        $params = [];
        if ($onlyActive) {
            $sql .= " AND status = 'Aktif'";
        }
        if ($search !== '') {
            $sql .= ' AND (kode LIKE :q1 OR nama LIKE :q2)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findProductById(int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM products WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return ?array<string, mixed> */
    public function findProductByKode(string $kode): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE kode = :kode LIMIT 1');
        $stmt->execute(['kode' => strtoupper(trim($kode))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existsProductKode(string $kode, ?int $excludeId = null): bool
    {
        $kode = strtoupper(trim($kode));
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE kode = :k AND id <> :id LIMIT 1');
            $stmt->execute(['k' => $kode, 'id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE kode = :k LIMIT 1');
            $stmt->execute(['k' => $kode]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function createProduct(string $kode, string $nama, string $satuan, string $harga, int $stockmin, int $stok, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (kode, nama, satuan, harga, stockmin, stok, status)
             VALUES (:k, :n, :sat, :h, :smin, :stok, :st)'
        );
        $stmt->execute([
            'k' => strtoupper(trim($kode)),
            'n' => $nama,
            'sat' => $satuan,
            'h' => $harga,
            'smin' => $stockmin,
            'stok' => $stok,
            'st' => $status,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateProduct(int $id, string $kode, string $nama, string $satuan, string $harga, int $stockmin, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE products SET kode = :k, nama = :n, satuan = :sat, harga = :h, stockmin = :smin, status = :st WHERE id = :id'
        );
        $stmt->execute([
            'k' => strtoupper(trim($kode)),
            'n' => $nama,
            'sat' => $satuan,
            'h' => $harga,
            'smin' => $stockmin,
            'st' => $status,
            'id' => $id,
        ]);
    }

    public function updateProductStock(int $productId, int $newStock): void
    {
        $stmt = $this->pdo->prepare('UPDATE products SET stok = :stok WHERE id = :id');
        $stmt->execute(['stok' => $newStock, 'id' => $productId]);
    }

    /** @return list<array<string, mixed>> */
    public function listRackets(bool $onlyActive = false, string $search = ''): array
    {
        $sql = 'SELECT * FROM rackets WHERE 1=1';
        $params = [];
        if ($onlyActive) {
            $sql .= " AND status = 'Aktif'";
        }
        if ($search !== '') {
            $sql .= ' AND (kode LIKE :q1 OR nama LIKE :q2)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findRacketById(int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM rackets WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existsRacketKode(string $kode, ?int $excludeId = null): bool
    {
        $kode = strtoupper(trim($kode));
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM rackets WHERE kode = :k AND id <> :id LIMIT 1');
            $stmt->execute(['k' => $kode, 'id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM rackets WHERE kode = :k LIMIT 1');
            $stmt->execute(['k' => $kode]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function createRacket(string $kode, string $nama, string $hargaSewa, int $stok, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rackets (kode, nama, harga_sewa, stok, status) VALUES (:k, :n, :h, :stok, :st)'
        );
        $stmt->execute([
            'k' => strtoupper(trim($kode)),
            'n' => $nama,
            'h' => $hargaSewa,
            'stok' => $stok,
            'st' => $status,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateRacket(int $id, string $kode, string $nama, string $hargaSewa, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rackets SET kode = :k, nama = :n, harga_sewa = :h, status = :st WHERE id = :id'
        );
        $stmt->execute([
            'k' => strtoupper(trim($kode)),
            'n' => $nama,
            'h' => $hargaSewa,
            'st' => $status,
            'id' => $id,
        ]);
    }

    public function updateRacketStock(int $racketId, int $newStock): void
    {
        $stmt = $this->pdo->prepare('UPDATE rackets SET stok = :stok WHERE id = :id');
        $stmt->execute(['stok' => $newStock, 'id' => $racketId]);
    }

    public function recordMovement(?int $transactionId, string $itemType, ?int $productId, ?int $racketId, string $jenis, int $qty, string $catatan, int $createdBy): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_movements (transaction_id, item_type, product_id, racket_id, jenis, qty, catatan, created_by, created_at)
             VALUES (:tid, :tp, :pid, :rid, :jns, :qty, :cat, :by, :cr)'
        );
        $stmt->execute([
            'tid' => $transactionId,
            'tp' => $itemType,
            'pid' => $productId,
            'rid' => $racketId,
            'jns' => $jenis,
            'qty' => $qty,
            'cat' => substr($catatan, 0, 255),
            'by' => $createdBy,
            'cr' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function listMovements(int $limit = 60): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, p.nama AS product_name, p.kode AS product_kode,
                    rk.nama AS racket_name, rk.kode AS racket_kode,
                    u.nama_lengkap AS actor_name, t.nomor_transaksi
             FROM inventory_movements m
             LEFT JOIN products p ON p.id = m.product_id
             LEFT JOIN rackets rk ON rk.id = m.racket_id
             JOIN users u ON u.id = m.created_by
             LEFT JOIN transactions t ON t.id = m.transaction_id
             ORDER BY m.created_at DESC, m.id DESC LIMIT ' . (int) $limit
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function listUnreturnedRentals(): array
    {
        $sql = "SELECT rr.*, rk.kode AS racket_kode, rk.nama AS racket_name,
                       t.nomor_transaksi, t.status AS transaction_status,
                       u.nama_lengkap AS penyewa_name, r.kode_booking
                FROM racket_rentals rr
                JOIN rackets rk ON rk.id = rr.racket_id
                JOIN transactions t ON t.id = rr.transaction_id
                JOIN users u ON u.id = t.user_id
                LEFT JOIN reservations r ON r.id = t.reservation_id
                WHERE t.status = 'Lunas' AND rr.qty_dikembalikan < rr.qty
                ORDER BY t.created_at DESC, rr.id DESC";
        return $this->pdo->query($sql)->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findRentalById(int $rentalId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT rr.*, t.status AS transaction_status, t.nomor_transaksi
                FROM racket_rentals rr
                JOIN transactions t ON t.id = rr.transaction_id
                WHERE rr.id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $rentalId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function tryInsertReturnAction(string $actionKey, int $rentalId): bool
    {
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO return_actions (action_key, rental_id) VALUES (:k, :rid)');
        $stmt->execute(['k' => $actionKey, 'rid' => $rentalId]);
        return $stmt->rowCount() > 0;
    }

    public function updateRentalReturned(int $rentalId, int $newQtyReturned): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE racket_rentals SET qty_dikembalikan = :q, returned_at = :rt WHERE id = :id'
        );
        $stmt->execute([
            'q' => $newQtyReturned,
            'rt' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'id' => $rentalId,
        ]);
    }
}
