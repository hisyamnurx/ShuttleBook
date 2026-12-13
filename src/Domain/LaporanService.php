<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;

/** Mewakili periode laporan. Application\LaporanService menjalankan kueri agregasi pada basis data. */
final class LaporanService
{
    public function __construct(
        private readonly DateTimeImmutable $periodeMulai,
        private readonly DateTimeImmutable $periodeSelesai
    ) {}

    public function getPeriodeMulai(): DateTimeImmutable { return $this->periodeMulai; }
    public function getPeriodeSelesai(): DateTimeImmutable { return $this->periodeSelesai; }

    public function ringkasPendapatan(): array
    {
        return ['mulai' => $this->periodeMulai->format('Y-m-d'), 'selesai' => $this->periodeSelesai->format('Y-m-d')];
    }

    public function ringkasBooking(): array
    {
        return ['mulai' => $this->periodeMulai->format('Y-m-d'), 'selesai' => $this->periodeSelesai->format('Y-m-d')];
    }

    public function produkTerjual(): array
    {
        return [];
    }

    public function export(string $format): string
    {
        return strtolower($format) === 'pdf' ? 'application/pdf' : 'text/csv';
    }
}
