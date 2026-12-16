<?php
declare(strict_types=1);

namespace ShuttleBook\Repository;

use PDO;

/**
 * Mengambil data lapangan dan jadwal, mengunci slot, serta memeriksa benturan waktu.
 */
final class CourtScheduleRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function listCourts(bool $onlyActive = true): array
    {
        $sql = 'SELECT c.*, COALESCE(AVG(rt.nilai), 0) AS avg_rating, COUNT(rt.id) AS total_rating
                FROM courts c
                LEFT JOIN ratings rt ON rt.court_id = c.id';
        if ($onlyActive) {
            $sql .= " WHERE c.status = 'Aktif'";
        }
        $sql .= ' GROUP BY c.id ORDER BY c.id ASC';
        return $this->pdo->query($sql)->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findCourtById(int $courtId, bool $lock = false): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM courts WHERE id = :id LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute(['id' => $courtId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existsCourtName(string $nama, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM courts WHERE nama = :nama AND id <> :id LIMIT 1');
            $stmt->execute(['nama' => $nama, 'id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM courts WHERE nama = :nama LIMIT 1');
            $stmt->execute(['nama' => $nama]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function createCourt(string $nama, string $deskripsi, string $hargaPerJam, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO courts (nama, deskripsi, harga_per_jam, status) VALUES (:nama, :des, :harga, :st)'
        );
        $stmt->execute(['nama' => $nama, 'des' => $deskripsi, 'harga' => $hargaPerJam, 'st' => $status]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateCourt(int $id, string $nama, string $deskripsi, string $hargaPerJam, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE courts SET nama = :nama, deskripsi = :des, harga_per_jam = :harga, status = :st WHERE id = :id'
        );
        $stmt->execute(['nama' => $nama, 'des' => $deskripsi, 'harga' => $hargaPerJam, 'st' => $status, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function listSchedulesByDate(string $tanggal, ?int $courtId = null, bool $onlyActiveCourts = true): array
    {
        $sql = 'SELECT s.*, c.nama AS court_name, c.deskripsi AS court_desc, c.harga_per_jam, c.status AS court_status,
                       r.id AS active_reservation_id, r.kode_booking, r.status AS reservation_status, r.expires_at
                FROM schedules s
                JOIN courts c ON c.id = s.court_id
                LEFT JOIN reservation_slots rs ON rs.active_schedule_id=s.id
                LEFT JOIN reservations r ON r.id=rs.reservation_id OR (rs.reservation_id IS NULL AND r.active_schedule_id=s.id)
                WHERE s.tanggal = :tanggal';
        $params = ['tanggal' => $tanggal];
        if ($onlyActiveCourts) {
            $sql .= " AND c.status = 'Aktif'";
        }
        if ($courtId !== null && $courtId > 0) {
            $sql .= ' AND s.court_id = :cid';
            $params['cid'] = $courtId;
        }
        $sql .= ' ORDER BY s.court_id ASC, s.jam_mulai ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function listAdminSchedules(?string $tanggal = null, ?int $courtId = null, int $limit = 150): array
    {
        $sql = 'SELECT s.*, c.nama AS court_name, c.harga_per_jam, r.kode_booking, r.status AS reservation_status
                FROM schedules s
                JOIN courts c ON c.id = s.court_id
                LEFT JOIN reservation_slots rs ON rs.active_schedule_id=s.id
                LEFT JOIN reservations r ON r.id=rs.reservation_id OR (rs.reservation_id IS NULL AND r.active_schedule_id=s.id)
                WHERE 1=1';
        $params = [];
        if ($tanggal !== null && $tanggal !== '') {
            $sql .= ' AND s.tanggal = :tanggal';
            $params['tanggal'] = $tanggal;
        }
        if ($courtId !== null && $courtId > 0) {
            $sql .= ' AND s.court_id = :cid';
            $params['cid'] = $courtId;
        }
        $sql .= ' ORDER BY s.tanggal DESC, s.court_id ASC, s.jam_mulai ASC LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return ?array<string, mixed> */
    public function findScheduleWithCourt(int $scheduleId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT s.*, c.nama AS court_name, c.deskripsi AS court_desc, c.harga_per_jam, c.status AS court_status
                FROM schedules s
                JOIN courts c ON c.id = s.court_id
                WHERE s.id = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $scheduleId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function lockCourts(array $ids): void
    {
        $list = implode(',', array_map('intval', $ids));
        $courts = $this->pdo->query("SELECT DISTINCT court_id FROM schedules WHERE id IN ($list) ORDER BY court_id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($courts as $id) {
            $this->findCourtById((int) $id, true);
        }
    }

    public function assertFreeInterval(array $slot): void
    {
        if ($this->hasOverlap((int) $slot['court_id'], $slot['tanggal'], $slot['jam_mulai'], $slot['jam_selesai'], (int) $slot['id'], true)) {
            throw new \RuntimeException('Waktu bertabrakan dengan reservasi lain. Pilih slot lain.');
        }
    }

    public function hasOverlap(int $courtId, string $tanggal, string $jamMulai, string $jamSelesai, ?int $excludeScheduleId = null, bool $occupiedOnly = false): bool
    {
        $sql = 'SELECT 1 FROM schedules
                WHERE court_id = :cid AND tanggal = :tgl AND jam_mulai < :end AND jam_selesai > :start';
        $params = [
            'cid' => $courtId,
            'tgl' => $tanggal,
            'start' => $jamMulai,
            'end' => $jamSelesai,
        ];
        if ($excludeScheduleId !== null) {
            $sql .= ' AND id <> :ex';
            $params['ex'] = $excludeScheduleId;
        }
        if ($occupiedOnly) {
            $sql .= " AND status_slot IN ('Ditahan','Terpesan')";
        }
        $sql .= ' LIMIT 1' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    public function createSchedule(int $courtId, string $tanggal, string $jamMulai, string $jamSelesai, string $statusSlot = 'Tersedia'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO schedules (court_id, tanggal, jam_mulai, jam_selesai, status_slot)
             VALUES (:cid, :tgl, :start, :end, :st)'
        );
        $stmt->execute([
            'cid' => $courtId,
            'tgl' => $tanggal,
            'start' => $jamMulai,
            'end' => $jamSelesai,
            'st' => $statusSlot,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateSchedule(int $scheduleId, string $jamMulai, string $jamSelesai, string $statusSlot): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE schedules SET jam_mulai = :start, jam_selesai = :end, status_slot = :st WHERE id = :id'
        );
        $stmt->execute([
            'start' => $jamMulai,
            'end' => $jamSelesai,
            'st' => $statusSlot,
            'id' => $scheduleId,
        ]);
    }

    public function updateStatusSlot(int $scheduleId, string $statusSlot): void
    {
        $stmt = $this->pdo->prepare('UPDATE schedules SET status_slot = :st WHERE id = :id');
        $stmt->execute(['st' => $statusSlot, 'id' => $scheduleId]);
    }

    /** @return array<int, int> Jumlah slot tersedia per court_id pada tanggal yang dipilih. */
    public function countAvailableByCourt(string $tanggal, ?\DateTimeImmutable $now = null): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT court_id, COUNT(*) AS cnt FROM schedules
             WHERE tanggal = :tgl AND status_slot = 'Tersedia' AND TIMESTAMP(tanggal,jam_selesai) > :now
             GROUP BY court_id"
        );
        $stmt->execute(['tgl' => $tanggal, 'now' => ($now ?? new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $map[(int) $r['court_id']] = (int) $r['cnt'];
        }
        return $map;
    }
}
