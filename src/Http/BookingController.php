<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\{AuthService, BookingService, CartService, ExpiryService, RatingService, TransaksiService};
use ShuttleBook\Domain\Role;
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{CourtScheduleRepository, ReservationRepository, TransactionRepository};

final class BookingController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly BookingService $bookingService,
        private readonly RatingService $ratingService,
        private readonly ExpiryService $expiry,
        private readonly ReservationRepository $reservations,
        private readonly CourtScheduleRepository $courts,
        private readonly TransactionRepository $transactions,
        private readonly CartService $cart
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function create(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }

        $tanggal = isset($post['tanggal']) ? trim((string) $post['tanggal']) : null;
        $courtId = isset($post['court_id']) && ctype_digit((string) $post['court_id']) ? (int) $post['court_id'] : null;
        $scheduleId = isset($post['schedule_id']) && ctype_digit((string) $post['schedule_id']) ? (int) $post['schedule_id'] : null;

        try {
            $this->bookingService->validateSelection($tanggal, $courtId, $scheduleId);
            $extra = $post['extra_slots'] ?? [];
            if (!is_array($extra)) throw new \InvalidArgumentException('Pilihan slot tidak valid.');
            foreach ($extra as $id) {
                if (!is_string($id) || !ctype_digit($id) || (int) $id < 1) {
                    throw new \InvalidArgumentException('Pilihan slot tidak valid.');
                }
            }
            $created = $this->bookingService->buatReservasi($user->getId(), (int) $scheduleId, array_map('intval', $extra), $tanggal, $courtId);
            $this->cart->attachReservation((int) $created['id']);
            $this->session->flash('success', "Pilihan jadwal berhasil ditahan (Kode: {$created['kode_booking']}). Silakan periksa keranjang & selesaikan pembayaran.");
            View::redirect('/checkout');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            $qs = http_build_query([
                'tanggal' => $tanggal ?: date('Y-m-d'),
                'court_id' => $courtId ?: '',
            ]);
            View::redirect('/jadwal?' . $qs);
        }
    }

    public function history(): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $search = trim((string) ($_GET['q'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? ''));
        $dateFrom = trim((string) ($_GET['dari'] ?? ''));
        $dateTo = trim((string) ($_GET['sampai'] ?? ''));
        $tab = trim((string) ($_GET['tab'] ?? 'reservasi'));

        $uid = $user->getRole() === Role::ADMIN ? null : $user->getId();
        $resList = $this->reservations->listFiltered($uid, $search, $status, $dateFrom, $dateTo);
        $trxList = $this->transactions->listTransactions($uid, $search, $tab === 'transaksi' ? $status : '', $dateFrom, $dateTo);

        $this->view->render('public/history', array_merge(
            $this->sharedPublicData('Riwayat Reservasi & Transaksi | ShuttleBook', 'riwayat', $this->cart->getTotalBadgeCount()),
            [
                'tab' => $tab,
                'search' => $search,
                'status' => $status,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'reservations' => $resList,
                'transactions' => $trxList,
            ]
        ));
    }

    public function detail(TransaksiService $transaksi): void
    {
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $this->expiry->releaseExpiredHolds();

        $id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
        $res = $id > 0 ? $this->reservations->findDetailedById($id) : null;

        if (!$res || ($user->getRole() !== Role::ADMIN && (int) $res['user_id'] !== $user->getId())) {
            $this->session->flash('error', 'Data reservasi tidak ditemukan atau Anda tidak memiliki akses.');
            View::redirect('/riwayat');
            return;
        }

        // Gunakan rincian yang sama dengan invoice setelah hak akses reservasi diperiksa.
        $purchase = !empty($res['transaction_id'])
            ? $transaksi->getTransactionDetail((int) $res['transaction_id'])
            : null;
        $histories = $this->reservations->listHistories($id);
        $targetDate = trim((string) ($_GET['tanggal_baru'] ?? date('Y-m-d')));
        if ($targetDate < date('Y-m-d')) {
            $targetDate = date('Y-m-d');
        }
        $courtsList = $this->courts->listCourts(true);
        if (!empty($res['slots'])) $targetDate = $res['tanggal'];
        $availableReplacements = array_values(array_filter(
            $this->courts->listSchedulesByDate($targetDate, null, true),
            static fn (array $s): bool => $s['status_slot'] === 'Tersedia' && (int) $s['id'] !== (int) $res['schedule_id']
        ));

        $this->view->render('public/reservation_detail', array_merge(
            $this->sharedPublicData("Detail {$res['kode_booking']} | ShuttleBook", 'riwayat', $this->cart->getTotalBadgeCount()),
            [
                'res' => $res,
                'histories' => $histories,
                'purchase' => $purchase,
                'adjustments' => $this->reservations->listAdjustments($id),
                'targetDate' => $targetDate,
                'courts' => $courtsList,
                'availableReplacements' => $availableReplacements,
            ]
        ));
    }

    public function reschedule(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $resId = isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id']) ? (int) $post['reservation_id'] : 0;
        $newSchedId = isset($post['new_schedule_id']) && ctype_digit((string) $post['new_schedule_id']) ? (int) $post['new_schedule_id'] : 0;
        $alasan = trim((string) ($post['alasan'] ?? ''));

        try {
            $out = $this->bookingService->reschedule($resId, $newSchedId, $user->getId(), $user->getRole() === Role::ADMIN, $alasan, trim((string) ($post['selisih_simulasi'] ?? '')), (int) ($post['source_schedule_id'] ?? 0));
            $this->session->flash('success', "Jadwal reservasi berhasil diubah ke {$out['new_slot']}.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/reservasi/detail?id=' . $resId);
    }

    public function cancel(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $resId = isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id']) ? (int) $post['reservation_id'] : 0;
        $alasan = trim((string) ($post['alasan'] ?? ''));

        try {
            $this->bookingService->batalkan($resId, $user->getId(), $alasan, $user->getRole() === Role::ADMIN);
            if ($this->cart->getReservationId() === $resId) {
                $this->cart->attachReservation(null);
            }
            $this->session->flash('success', 'Reservasi berhasil dibatalkan dan slot jadwal telah dilepaskan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/reservasi/detail?id=' . $resId);
    }

    public function submitRating(array $post): void
    {
        if (!$this->requireCsrf($post)) {
            return;
        }
        $user = $this->requireAuth();
        if (!$user) {
            return;
        }
        $resId = isset($post['reservation_id']) && ctype_digit((string) $post['reservation_id']) ? (int) $post['reservation_id'] : 0;
        $nilai = $post['nilai'] ?? '';
        $ulasan = (string) ($post['ulasan'] ?? '');

        try {
            $this->ratingService->submitRating($resId, $user->getId(), $nilai, $ulasan);
            $this->session->flash('success', 'Terima kasih! Ulasan dan rating lapangan Anda berhasil disimpan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        View::redirect('/reservasi/detail?id=' . $resId);
    }
}
