<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use ShuttleBook\Application\{BookingService, ExpiryService};
use ShuttleBook\Infrastructure\Database;
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository, TransactionRepository};

if ($argc < 4) {
    fwrite(STDERR, "Cara pakai: php concurrent_book_worker.php <userId> <scheduleId> <startEpochMs>\n");
    exit(2);
}

$userId = (int) $argv[1];
$scheduleId = (int) $argv[2];
$startMs = (float) $argv[3];

while (microtime(true) * 1000 < $startMs) {
    usleep(1000);
}

try {
    $pdo = Database::connect();
    $courtRepo = new CourtScheduleRepository($pdo);
    $resRepo = new ReservationRepository($pdo);
    $trxRepo = new TransactionRepository($pdo);
    $expiry = new ExpiryService($pdo, $resRepo, $courtRepo, $trxRepo);
    $booking = new BookingService($pdo, $courtRepo, $resRepo, $trxRepo, $expiry);

    $result = $booking->buatReservasi($userId, $scheduleId);
    echo json_encode(['ok' => true, 'user_id' => $userId, 'reservation_id' => $result['id'], 'kode_booking' => $result['kode_booking']]) . "\n";
    exit(0);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'user_id' => $userId, 'error' => $e->getMessage()]) . "\n";
    exit(1);
}
