<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use ShuttleBook\Infrastructure\DecimalMath;

/** Mencakup beberapa percobaan pembayaran. Hanya satu Paid per transaksi. */
final class Pembayaran
{
    public function __construct(
        private readonly int $id,
        private readonly int $transactionId,
        private readonly MetodeBayar $metode,
        private readonly ?string $gatewayRef,
        private readonly string $nominal,
        private readonly ?string $uangDiterima,
        private readonly string $kembalian,
        private readonly StatusBayar $status,
        private readonly ?DateTimeImmutable $paidAt,
        private readonly ?int $diprosesOleh
    ) {}

    public function getId(): int { return $this->id; }
    public function getTransactionId(): int { return $this->transactionId; }
    public function getMetode(): MetodeBayar { return $this->metode; }
    public function getGatewayRef(): ?string { return $this->gatewayRef; }
    public function getNominal(): string { return $this->nominal; }
    public function getUangDiterima(): ?string { return $this->uangDiterima; }
    public function getKembalian(): string { return $this->kembalian; }
    public function getStatus(): StatusBayar { return $this->status; }
    public function getPaidAt(): ?DateTimeImmutable { return $this->paidAt; }
    public function getDiprosesOleh(): ?int { return $this->diprosesOleh; }

    public function prosesCash(string $uangDiterima, int $adminId): self
    {
        if (DecimalMath::cmp($uangDiterima, $this->nominal) < 0) {
            throw new InvalidArgumentException('Uang diterima kurang dari total tagihan.');
        }
        $kembalian = DecimalMath::sub($uangDiterima, $this->nominal);
        return new self(
            $this->id,
            $this->transactionId,
            MetodeBayar::CASH,
            null,
            $this->nominal,
            $uangDiterima,
            $kembalian,
            StatusBayar::PAID,
            new DateTimeImmutable('now'),
            $adminId
        );
    }

    public function prosesDigital(string $referensi): self
    {
        return new self(
            $this->id,
            $this->transactionId,
            $this->metode,
            $referensi,
            $this->nominal,
            null,
            '0.00',
            StatusBayar::PAID,
            new DateTimeImmutable('now'),
            null
        );
    }

    public function validasiCallback(array $payload): bool
    {
        return isset($payload['gateway_ref'], $payload['nominal'], $payload['status'])
            && $this->gatewayRef === (string) $payload['gateway_ref']
            && DecimalMath::cmp((string) $payload['nominal'], $this->nominal) === 0;
    }
}
