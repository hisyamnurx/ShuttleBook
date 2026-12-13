<?php
declare(strict_types=1);

/**
 * Mengisi jadwal hari ini hingga 14 hari ke depan dan menambahkan contoh transaksi. Skrip dapat
 * dijalankan kembali tanpa menghapus data lain.
 */
require dirname(__DIR__) . '/bootstrap.php';

use ShuttleBook\Infrastructure\Database;

$pdo = Database::connect();
$today = new DateTimeImmutable('today');
$nowStr = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

$pdo->beginTransaction();
try {
    // 1. Ambil daftar lapangan aktif.
    $courts = $pdo->query("SELECT id, nama, harga_per_jam FROM courts WHERE status = 'Aktif' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

    // 2. Buat slot tanpa tumpang tindih dari hari ini hingga 14 hari ke depan.
    $candidateSlots = [
        ['08:00:00', '09:00:00'],
        ['10:00:00', '11:00:00'],
        ['12:00:00', '13:00:00'],
        ['14:00:00', '15:00:00'],
        ['15:00:00', '16:00:00'],
        ['16:00:00', '17:00:00'],
        ['18:00:00', '19:00:00'],
        ['19:00:00', '20:00:00'],
        ['20:00:00', '21:00:00'],
        ['21:00:00', '22:00:00'],
    ];

    $checkOverlap = $pdo->prepare(
        'SELECT COUNT(*) FROM schedules WHERE court_id = :c AND tanggal = :d AND jam_mulai < :end AND jam_selesai > :start'
    );
    $insertSlot = $pdo->prepare(
        "INSERT INTO schedules (court_id, tanggal, jam_mulai, jam_selesai, status_slot) VALUES (:c, :d, :s, :e, 'Tersedia')"
    );

    $slotsAdded = 0;
    for ($offset = 0; $offset <= 14; $offset++) {
        $dateStr = $today->modify("+{$offset} days")->format('Y-m-d');
        foreach ($courts as $court) {
            foreach ($candidateSlots as [$start, $end]) {
                $checkOverlap->execute([
                    'c' => $court['id'],
                    'd' => $dateStr,
                    'start' => $start,
                    'end' => $end,
                ]);
                if ((int) $checkOverlap->fetchColumn() === 0) {
                    $insertSlot->execute([
                        'c' => $court['id'],
                        'd' => $dateStr,
                        's' => $start,
                        'e' => $end,
                    ]);
                    $slotsAdded++;
                }
            }
        }
    }

    // Cari slot berstatus Tersedia berdasarkan ID lapangan, tanggal, dan jam.
    $findSlot = $pdo->prepare(
        'SELECT s.id, s.court_id, s.tanggal, s.jam_mulai, s.jam_selesai, s.status_slot, c.nama AS court_name, c.harga_per_jam
         FROM schedules s JOIN courts c ON c.id = s.court_id
         WHERE s.court_id = :c AND s.tanggal = :d AND s.jam_mulai = :t LIMIT 1'
    );

    $d0 = $today->format('Y-m-d');
    $d1 = $today->modify('+1 day')->format('Y-m-d');
    $d2 = $today->modify('+2 days')->format('Y-m-d');

    // Jika tersedia, tandai Lapangan C besok pukul 21.00-22.00 untuk pemeliharaan.
    $findSlot->execute(['c' => 3, 'd' => $d1, 't' => '21:00:00']);
    $maintSlot = $findSlot->fetch(PDO::FETCH_ASSOC);
    if ($maintSlot && $maintSlot['status_slot'] === 'Tersedia') {
        $pdo->prepare("UPDATE schedules SET status_slot = 'Maintenance' WHERE id = ?")->execute([$maintSlot['id']]);
    }

    // 3. Reservasi Confirmed untuk rizky_r (ID 2) di Lapangan A besok pukul 19.00-20.00.
    $existsConf = $pdo->query("SELECT id FROM reservations WHERE kode_booking = 'SB-DEMO-CONF-01'")->fetchColumn();
    if (!$existsConf) {
        $findSlot->execute(['c' => 1, 'd' => $d1, 't' => '19:00:00']);
        $slot = $findSlot->fetch(PDO::FETCH_ASSOC);
        if ($slot && $slot['status_slot'] === 'Tersedia') {
            $exp = $today->modify('+1 day')->format('Y-m-d 19:00:00');
            $pdo->prepare(
                "INSERT INTO reservations (kode_booking, user_id, schedule_id, status, total_lapangan, created_at, expires_at)
                 VALUES ('SB-DEMO-CONF-01', 2, :sid, 'Confirmed', :tot, :cr, :ex)"
            )->execute(['sid' => $slot['id'], 'tot' => $slot['harga_per_jam'], 'cr' => $nowStr, 'ex' => $exp]);
            $resId = (int) $pdo->lastInsertId();
            $pdo->prepare("UPDATE schedules SET status_slot = 'Terpesan' WHERE id = ?")->execute([$slot['id']]);
            $pdo->prepare(
                "INSERT INTO reservation_histories (reservation_id, status_lama, status_baru, catatan, changed_by, created_at)
                 VALUES (?, 'Menunggu Pembayaran', 'Confirmed', 'Demo reservasi dikonfirmasi untuk uji reschedule/batal.', 1, ?)"
            )->execute([$resId, $nowStr]);

            $snap = json_encode([
                'name' => $slot['court_name'],
                'date' => $slot['tanggal'],
                'start' => $slot['jam_mulai'],
                'end' => $slot['jam_selesai'],
                'amount' => $slot['harga_per_jam'],
            ], JSON_UNESCAPED_UNICODE);
            // Total Rp85.000 terdiri dari sewa lapangan Rp60.000, satu raket Rp15.000, dan dua botol air mineral Rp10.000.
            $pdo->prepare(
                "INSERT INTO transactions (nomor_transaksi, user_id, reservation_id, subtotal, grand_total, status, created_at, booking_snapshot)
                 VALUES ('TRX-DEMO-CONF-01', 2, :rid, '85000.00', '85000.00', 'Lunas', :cr, :snap)"
            )->execute(['rid' => $resId, 'cr' => $nowStr, 'snap' => $snap]);
            $txnId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO transaction_items (transaction_id, product_id, nama_item, qty, harga_satuan)
                 VALUES (?, 1, 'Air Mineral', 2, '5000.00')"
            )->execute([$txnId]);
            $pdo->prepare(
                "INSERT INTO racket_rentals (transaction_id, racket_id, qty, harga_satuan, qty_dikembalikan, returned_at, nama_item)
                 VALUES (?, 1, 1, '15000.00', 0, NULL, 'Raket Latihan')"
            )->execute([$txnId]);
            $pdo->prepare(
                "INSERT INTO payments (transaction_id, metode, gateway_ref, nominal, uang_diterima, kembalian, status, paid_at, diproses_oleh)
                 VALUES (?, 'QRIS', 'MOCK-QRIS-DEMO-01', '85000.00', NULL, '0.00', 'Paid', ?, NULL)"
            )->execute([$txnId, $nowStr]);
        }
    }

    // 4. Reservasi fajar_n (ID 3) di Lapangan B lusa pukul 19.00 berstatus Menunggu Pembayaran dengan transaksi Pending.
    $existsPend = $pdo->query("SELECT id FROM reservations WHERE kode_booking = 'SB-DEMO-PEND-01'")->fetchColumn();
    if (!$existsPend) {
        $findSlot->execute(['c' => 2, 'd' => $d2, 't' => '19:00:00']);
        $slot = $findSlot->fetch(PDO::FETCH_ASSOC);
        if ($slot && $slot['status_slot'] === 'Tersedia') {
            // Tahan slot demo selama empat jam agar pembayaran tunai dan digital dapat dicoba.
            $exp = (new DateTimeImmutable('+4 hours'))->format('Y-m-d H:i:s');
            $pdo->prepare(
                "INSERT INTO reservations (kode_booking, user_id, schedule_id, status, total_lapangan, created_at, expires_at)
                 VALUES ('SB-DEMO-PEND-01', 3, :sid, 'Menunggu Pembayaran', :tot, :cr, :ex)"
            )->execute(['sid' => $slot['id'], 'tot' => $slot['harga_per_jam'], 'cr' => $nowStr, 'ex' => $exp]);
            $resId = (int) $pdo->lastInsertId();
            $pdo->prepare("UPDATE schedules SET status_slot = 'Ditahan' WHERE id = ?")->execute([$slot['id']]);
            $snap = json_encode([
                'name' => $slot['court_name'],
                'date' => $slot['tanggal'],
                'start' => $slot['jam_mulai'],
                'end' => $slot['jam_selesai'],
                'amount' => $slot['harga_per_jam'],
            ], JSON_UNESCAPED_UNICODE);
            $pdo->prepare(
                "INSERT INTO transactions (nomor_transaksi, user_id, reservation_id, subtotal, grand_total, status, created_at, payment_deadline_at, booking_snapshot)
                 VALUES ('TRX-DEMO-PEND-01', 3, :rid, '90000.00', '90000.00', 'Pending', :cr, :dl, :snap)"
            )->execute(['rid' => $resId, 'cr' => $nowStr, 'dl' => $exp, 'snap' => $snap]);
            $txnId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO racket_rentals (transaction_id, racket_id, qty, harga_satuan, qty_dikembalikan, returned_at, nama_item)
                 VALUES (?, 2, 1, '20000.00', 0, NULL, 'Raket Ringan')"
            )->execute([$txnId]);
        }
    }

    // 5. Siapkan reservasi Selesai milik rizky_r (ID 2) yang belum dinilai untuk menguji FR-16.
    $existsDone = $pdo->query("SELECT id FROM reservations WHERE kode_booking = 'SB-DEMO-DONE-01'")->fetchColumn();
    if (!$existsDone) {
        // Gunakan jadwal yang sudah berlalu dan tidak memiliki reservasi aktif.
        $pastSlot = $pdo->query(
            "SELECT s.id, s.court_id, s.tanggal, s.jam_mulai, s.jam_selesai, c.nama AS court_name, c.harga_per_jam
             FROM schedules s JOIN courts c ON c.id = s.court_id
             LEFT JOIN reservations r ON r.schedule_id = s.id
             WHERE s.tanggal < '{$d0}' AND r.id IS NULL ORDER BY s.tanggal DESC LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        if ($pastSlot) {
            $crPast = $pastSlot['tanggal'] . ' 08:00:00';
            $exPast = $pastSlot['tanggal'] . ' 08:15:00';
            $pdo->prepare(
                "INSERT INTO reservations (kode_booking, user_id, schedule_id, status, total_lapangan, created_at, expires_at)
                 VALUES ('SB-DEMO-DONE-01', 2, :sid, 'Selesai', :tot, :cr, :ex)"
            )->execute(['sid' => $pastSlot['id'], 'tot' => $pastSlot['harga_per_jam'], 'cr' => $crPast, 'ex' => $exPast]);
            $resId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO reservation_histories (reservation_id, status_lama, status_baru, catatan, changed_by, created_at)
                 VALUES (?, 'Confirmed', 'Selesai', 'Sesi permainan selesai dan siap diberi rating.', 1, ?)"
            )->execute([$resId, $nowStr]);
        }
    }

    // 6. Siapkan transaksi POS Pending tanpa reservasi untuk mencoba pembayaran tunai.
    $existsPosPend = $pdo->query("SELECT id FROM transactions WHERE nomor_transaksi = 'TRX-DEMO-POS-01'")->fetchColumn();
    if (!$existsPosPend) {
        $pdo->prepare(
            "INSERT INTO transactions (nomor_transaksi, user_id, reservation_id, subtotal, grand_total, status, created_at)
             VALUES ('TRX-DEMO-POS-01', 4, NULL, '45000.00', '45000.00', 'Pending', ?)"
        )->execute([$nowStr]);
        $txnId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO transaction_items (transaction_id, product_id, nama_item, qty, harga_satuan)
             VALUES (?, 3, 'Shuttlecock', 1, '25000.00'), (?, 4, 'Grip Raket', 1, '20000.00')"
        )->execute([$txnId, $txnId]);
    }

    $pdo->commit();
    echo "Demo seed selesai. Slot jadwal baru ditambahkan: {$slotsAdded}\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Gagal seed_demo: ' . $e->getMessage() . "\n");
    exit(1);
}
