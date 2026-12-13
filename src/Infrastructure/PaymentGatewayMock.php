<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

/**
 * Menyimulasikan pembayaran QRIS, dompet digital, dan transfer bank. Tanda tangan HMAC-SHA256
 * digunakan untuk memeriksa keaslian hasil simulasi.
 */
final class PaymentGatewayMock
{
    private string $secret;

    public function __construct(?string $secret = null)
    {
        $this->secret = $secret ?? Config::get('PAYMENT_MOCK_SECRET', 'shuttlebook-sandbox-secret');
    }

    public function generateReference(string $metode): string
    {
        $prefix = match ($metode) {
            'QRIS' => 'SB-QRIS',
            'E-Wallet' => 'SB-EWAL',
            'Transfer' => 'SB-VA',
            default => 'SB-GW',
        };
        return $prefix . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Menyiapkan petunjuk simulasi berupa nomor rekening virtual, kode dompet digital, atau data QR.
     *
     * @return array{channel: string, code: string, label: string, hint: string}
     */
    public function buildInstructions(string $metode, string $gatewayRef, string $nominal): array
    {
        $hashDigits = preg_replace('/\D/', '', substr(hash('sha256', $gatewayRef), 0, 18)) ?: '8800123456';
        $vaNumber = '8808' . str_pad(substr($hashDigits, 0, 12), 12, '0');

        return match ($metode) {
            'QRIS' => [
                'channel' => 'QRIS ShuttleBook Sandbox',
                'code' => "00020101021226580014ID.CO.SHUTTLEBOOK0215{$gatewayRef}5408{$nominal}5802ID5911SHUTTLEBOOK6010PURWOKERTO",
                'label' => 'Pindai QRIS atau gunakan simulator di bawah',
                'hint' => 'Mendukung simulasi pembayaran QRIS instan (berhasil, gagal, kedaluwarsa, maupun callback duplikat).',
            ],
            'E-Wallet' => [
                'channel' => 'E-Wallet Sandbox (GoPay / OVO / DANA)',
                'code' => 'EW-' . strtoupper(substr(hash('sha1', $gatewayRef), 0, 10)),
                'label' => 'Kode Tagihan E-Wallet',
                'hint' => 'Gunakan panel simulasi sandbox di bawah untuk menguji respon webhook callback E-Wallet.',
            ],
            default => [
                'channel' => 'Virtual Account Transfer (BCA / BRI / Mandiri)',
                'code' => $vaNumber,
                'label' => 'Nomor Virtual Account Sandbox',
                'hint' => 'Transfer nominal tepat ke nomor VA simulasi di atas, lalu uji callback gateway di bawah.',
            ],
        };
    }

    public function signPayload(string $gatewayRef, string $nominal, string $status): string
    {
        $canonical = $gatewayRef . '|' . DecimalMath::fromCents(DecimalMath::toCents($nominal)) . '|' . strtoupper($status);
        return hash_hmac('sha256', $canonical, $this->secret);
    }

    public function verifySignature(string $gatewayRef, string $nominal, string $status, string $signature): bool
    {
        if ($signature === '') {
            return false;
        }
        $expected = $this->signPayload($gatewayRef, $nominal, $status);
        return hash_equals($expected, $signature);
    }
}
