<?php
declare(strict_types=1);

namespace ShuttleBook\Http;

use ShuttleBook\Application\{AuthService, CartService, ExpiryService};
use ShuttleBook\Infrastructure\{CsrfToken, SessionManager};
use ShuttleBook\Repository\{CourtScheduleRepository, InventoryRepository, ReservationRepository};

final class HomeController extends BaseController
{
    public function __construct(
        AuthService $auth,
        SessionManager $session,
        CsrfToken $csrf,
        View $view,
        private readonly CourtScheduleRepository $courts,
        private readonly ReservationRepository $reservations,
        private readonly InventoryRepository $inventory,
        private readonly ExpiryService $expiry,
        private readonly CartService $cart
    ) {
        parent::__construct($auth, $session, $csrf, $view);
    }

    public function home(): void
    {
        $this->expiry->releaseExpiredHolds();

        $today = date('Y-m-d');
        $selectedDate = isset($_GET['tanggal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['tanggal'])
            ? (string) $_GET['tanggal']
            : $today;
        if ($selectedDate < $today) {
            $selectedDate = $today;
        }

        $courtsList = $this->courts->listCourts(true);
        $availMap = $this->courts->countAvailableByCourt($selectedDate);
        $recentRatings = $this->reservations->listRecentRatings(6);
        $products = array_slice($this->inventory->listProducts(true), 0, 4);

        $this->view->render('public/home', array_merge(
            $this->sharedPublicData('ShuttleBook | Reservasi Lapangan Badminton Purwokerto', 'beranda', $this->cart->getTotalBadgeCount()),
            [
                'selectedDate' => $selectedDate,
                'today' => $today,
                'courts' => $courtsList,
                'availMap' => $availMap,
                'recentRatings' => $recentRatings,
                'featuredProducts' => $products,
            ]
        ));
    }

    public function schedule(): void
    {
        $this->expiry->releaseExpiredHolds();

        $today = date('Y-m-d');
        $courtsList = $this->courts->listCourts(true);

        $rawDate = trim((string) ($_GET['tanggal'] ?? $today));
        $dateError = '';
        if ($rawDate === '') {
            $dateError = 'Pilih tanggal terlebih dahulu sebelum menampilkan jadwal.';
            $selectedDate = $today;
        } elseif ($rawDate < $today) {
            $dateError = 'Tanggal booking tidak boleh tanggal yang sudah lampau.';
            $selectedDate = $today;
        } else {
            $selectedDate = $rawDate;
        }

        $courtId = isset($_GET['court_id']) && ctype_digit((string) $_GET['court_id'])
            ? (int) $_GET['court_id']
            : (isset($courtsList[0]['id']) ? (int) $courtsList[0]['id'] : 0);

        $selectedCourt = null;
        foreach ($courtsList as $c) {
            if ((int) $c['id'] === $courtId) {
                $selectedCourt = $c;
                break;
            }
        }
        if (!$selectedCourt && isset($courtsList[0])) {
            $selectedCourt = $courtsList[0];
            $courtId = (int) $selectedCourt['id'];
        }

        // Gunakan slot lapangan terpilih untuk pilihan cepat dan seluruh lapangan untuk tampilan matriks.
        $courtSlots = $courtId > 0 ? $this->courts->listSchedulesByDate($selectedDate, $courtId, true) : [];
        $allDateSlots = $this->courts->listSchedulesByDate($selectedDate, null, true);

        // Susun tujuh tanggal mulai hari ini atau mengikuti rentang tanggal pilihan.
        $quickDays = [];
        for ($i = 0; $i < 7; $i++) {
            $d = date('Y-m-d', strtotime($today . " +{$i} days"));
            $quickDays[] = $d;
        }

        // Susun matriks jam dan lapangan.
        $matrixHours = [];
        $matrixByCourtHour = [];
        foreach ($allDateSlots as $sl) {
            $hKey = substr((string) $sl['jam_mulai'], 0, 5) . '-' . substr((string) $sl['jam_selesai'], 0, 5);
            $matrixHours[$hKey] = $hKey;
            $matrixByCourtHour[(int) $sl['court_id']][$hKey] = $sl;
        }
        ksort($matrixHours);

        $this->view->render('public/schedule', array_merge(
            $this->sharedPublicData('Jadwal & Booking Lapangan | ShuttleBook', 'jadwal', $this->cart->getTotalBadgeCount()),
            [
                'today' => $today,
                'selectedDate' => $selectedDate,
                'dateError' => $dateError,
                'courts' => $courtsList,
                'selectedCourt' => $selectedCourt,
                'courtSlots' => $courtSlots,
                'quickDays' => $quickDays,
                'matrixHours' => array_values($matrixHours),
                'matrixByCourtHour' => $matrixByCourtHour,
            ]
        ));
    }

    public function apiSchedule(): void
    {
        $this->expiry->releaseExpiredHolds();
        $today = date('Y-m-d');
        $tanggal = trim((string) ($_GET['tanggal'] ?? $today));
        if ($tanggal === '' || $tanggal < $today) {
            View::json(['ok' => false, 'message' => 'Tanggal tidak valid atau sudah lampau.'], 422);
            return;
        }
        $courtId = isset($_GET['court_id']) && ctype_digit((string) $_GET['court_id']) ? (int) $_GET['court_id'] : null;
        $slots = $this->courts->listSchedulesByDate($tanggal, $courtId, true);
        View::json(['ok' => true, 'tanggal' => $tanggal, 'slots' => $slots]);
    }

    public function about(): void
    {
        $this->view->render('public/about', $this->sharedPublicData('Tentang ShuttleBook', 'tentang', $this->cart->getTotalBadgeCount()));
    }
}
