<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use PDO;
use ShuttleBook\Application\{AdminService, AuthService, ExpiryService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\CourtScheduleRepository;

final class AdminCourtController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly PDO $pdo,
        private readonly CourtScheduleRepository $courts,
        private readonly AdminService $adminService,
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

        $filterDate = trim((string) ($_GET['tanggal'] ?? date('Y-m-d')));
        $filterCourt = isset($_GET['court_id']) && ctype_digit((string) $_GET['court_id']) ? (int) $_GET['court_id'] : null;

        $courtsList = $this->courts->listCourts(false);
        $schedulesList = $this->courts->listAdminSchedules($filterDate !== '' ? $filterDate : null, $filterCourt, 120);
        $pendingCount = (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();

        $this->view->render('admin/courts_schedules', array_merge(
            $this->sharedAdminData($admin, 'Lapangan & Jadwal | ShuttleBook', 'lapangan', $pendingCount),
            [
                'courts' => $courtsList,
                'schedules' => $schedulesList,
                'filterDate' => $filterDate,
                'filterCourt' => $filterCourt,
            ]
        ), 'layouts/admin');
    }

    public function saveCourt(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $id = isset($post['court_id']) && ctype_digit((string) $post['court_id']) && (int) $post['court_id'] > 0
            ? (int) $post['court_id']
            : null;
        try {
            $this->adminService->saveCourt($id, $post, $admin->getId());
            $this->session->flash('success', $id ? 'Data lapangan berhasil diperbarui.' : 'Lapangan baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/lapangan');
    }

    public function saveSchedule(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $id = isset($post['schedule_id']) && ctype_digit((string) $post['schedule_id']) && (int) $post['schedule_id'] > 0
            ? (int) $post['schedule_id']
            : null;
        $courtId = isset($post['court_id']) && ctype_digit((string) $post['court_id']) ? (int) $post['court_id'] : 0;
        $tanggal = trim((string) ($post['tanggal'] ?? ''));
        $jamMulai = trim((string) ($post['jam_mulai'] ?? ''));
        $jamSelesai = trim((string) ($post['jam_selesai'] ?? ''));
        $statusSlot = trim((string) ($post['status_slot'] ?? 'Tersedia'));

        try {
            $this->adminService->saveSchedule($id, $courtId, $tanggal, $jamMulai, $jamSelesai, $statusSlot, $admin->getId());
            $this->session->flash('success', 'Slot jadwal berhasil disimpan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/lapangan?tanggal=' . urlencode($tanggal));
    }

    public function generateBatch(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $admin = $this->requireAdmin();
        if (!$admin) {
            return;
        }
        $courtId = isset($post['court_id']) && ctype_digit((string) $post['court_id']) ? (int) $post['court_id'] : 0;
        $dateStart = trim((string) ($post['date_start'] ?? date('Y-m-d')));
        $dateEnd = trim((string) ($post['date_end'] ?? date('Y-m-d')));
        $hourStart = (int) ($post['hour_start'] ?? 8);
        $hourEnd = (int) ($post['hour_end'] ?? 22);

        try {
            $cnt = $this->adminService->generateBatchSchedules($courtId, $dateStart, $dateEnd, $hourStart, $hourEnd, $admin->getId());
            $this->session->flash('success', "Berhasil membuat {$cnt} slot jadwal baru tanpa tumpang tindih.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/admin/lapangan?tanggal=' . urlencode($dateStart) . '&court_id=' . $courtId);
    }
}
