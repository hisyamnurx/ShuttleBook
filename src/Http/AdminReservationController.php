<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use PDO;
use ShuttleBook\Application\{AdminService, AuthService, BookingService, ExpiryService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository};

final class AdminReservationController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly PDO $pdo,
        private readonly ReservationRepository $reservations,
        private readonly CourtScheduleRepository $courts,
        private readonly AdminService $adminService,
        private readonly BookingService $bookingService,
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

        $search = trim((string) ($_GET['q'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? ''));
        $dateFrom = trim((string) ($_GET['dari'] ?? ''));
        $dateTo = trim((string) ($_GET['sampai'] ?? ''));
        $detailId = isset($_GET['detail']) && ctype_digit((string) $_GET['detail']) ? (int) $_GET['detail'] : 0;

        $list = $this->reservations->listFiltered(null, $search, $status, $dateFrom, $dateTo, 120);
        $detail = $detailId > 0 ? $this->reservations->findDetailedById($detailId) : null;
        $histories = $detail ? $this->reservations->listHistories($detailId) : [];

        // Tampilkan slot mendatang yang tersedia untuk perubahan jadwal oleh Admin.
        $today = date('Y-m-d');
        $replacementDate = trim((string) ($_GET['tgl_pengganti'] ?? $today));
        if ($replacementDate < $today) {
            $replacementDate = $today;
        }
        if (!empty($detail['slots'])) $replacementDate = $detail['tanggal'];
        $availableSlots = array_values(array_filter(
            $this->courts->listSchedulesByDate($replacementDate, null, true),
            static fn (array $s): bool => $s['status_slot'] === 'Tersedia'
        ));

        $auditStmt = $this->pdo->query(
            'SELECT a.*, u.nama_lengkap AS actor_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC, a.id DESC LIMIT 60'
        );
        $auditLogs = $auditStmt->fetchAll();
        $pendingCount = (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();

        $this->view->render('admin/reservations', array_merge(
            $this->sharedAdminData($admin, 'Manajemen Reservasi | ShuttleBook', 'reservasi', $pendingCount),
            [
                'reservations' => $list,
                'detail' => $detail,
                'histories' => $histories,
                'adjustments' => $detail ? $this->reservations->listAdjustments($detailId) : [],
                'availableSlots' => $availableSlots,
                'replacementDate' => $replacementDate,
                'auditLogs' => $auditLogs,
                'filters' => compact('search', 'status', 'dateFrom', 'dateTo'),
            ]
        ), 'layouts/admin');
    }

    public function transition(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $resId = isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id']) ? (int) $post['reservation_id'] : 0;
        $target = trim((string) ($post['target_status'] ?? ''));
        $catatan = trim((string) ($post['catatan'] ?? ''));

        try {
            $this->adminService->transitionReservationStatus($resId, $target, $admin->getId(), $catatan);
            $this->session->flash('success', "Status reservasi berhasil diperbarui menjadi {$target}.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/reservasi?detail=' . $resId);
    }

    public function reschedule(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $resId = isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id']) ? (int) $post['reservation_id'] : 0;
        $newSlotId = isset($post['new_schedule_id']) && ctype_digit((string) $post['new_schedule_id']) ? (int) $post['new_schedule_id'] : 0;
        $alasan = trim((string) ($post['alasan'] ?? 'Reschedule oleh Admin'));

        try {
            $out = $this->bookingService->reschedule($resId, $newSlotId, $admin->getId(), true, $alasan, trim((string) ($post['selisih_simulasi'] ?? '')), (int) ($post['source_schedule_id'] ?? 0));
            $this->session->flash('success', "Reservasi dipindahkan ke {$out['new_slot']}.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/reservasi?detail=' . $resId);
    }

    public function settleRefund(array $post): void
    {
        if (!$this->requireCsrf($post) || !($admin = $this->requireAdmin())) {
            return;
        }
        $reservationId = filter_var($post['reservation_id'] ?? '', FILTER_VALIDATE_INT);
        $adjustmentId = filter_var($post['adjustment_id'] ?? '', FILTER_VALIDATE_INT);
        if ($reservationId > 0 && $adjustmentId > 0) {
            try {
                $this->bookingService->settleRefund($reservationId, $adjustmentId, $admin->getId());
                $this->session->flash('success', 'Status simulasi refund sudah diperiksa.');
            } catch (\RuntimeException $e) {
                $this->session->flash('error', $e->getMessage());
            }
        }
        View::redirect('/admin/reservasi?detail=' . (int) $reservationId);
    }
}
