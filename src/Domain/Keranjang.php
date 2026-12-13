<?php
declare(strict_types=1);

namespace ShuttleBook\Domain;

use ShuttleBook\Infrastructure\DecimalMath;

/** Objek sementara dalam sesi. Atribut items berisi daftar ItemKeranjang yang terpisah dari DetailTransaksi di basis data. */
final class Keranjang
{
    /** @param list<ItemKeranjang> $items */
    public function __construct(
        private readonly string $id,
        private readonly int $userId,
        private readonly array $items
    ) {}

    public function getId(): string { return $this->id; }
    public function getUserId(): int { return $this->userId; }

    /** @return list<ItemKeranjang> */
    public function getItems(): array { return $this->items; }

    public function tambahItem(ItemKeranjang $item): self
    {
        $updated = [];
        $merged = false;
        foreach ($this->items as $existing) {
            if ($existing->getKunci() === $item->getKunci()) {
                $updated[] = new ItemKeranjang(
                    $existing->getKunci(),
                    $item->getJenis(),
                    $item->getReferensiId(),
                    $existing->getQty() + $item->getQty(),
                    $item->getHargaSatuan()
                );
                $merged = true;
            } else {
                $updated[] = $existing;
            }
        }
        if (!$merged) {
            $updated[] = $item;
        }
        return new self($this->id, $this->userId, $updated);
    }

    public function hapusItem(string $kunci): self
    {
        $filtered = array_values(array_filter(
            $this->items,
            static fn (ItemKeranjang $i): bool => $i->getKunci() !== $kunci
        ));
        return new self($this->id, $this->userId, $filtered);
    }

    public function hitungTotal(): string
    {
        $sum = '0.00';
        foreach ($this->items as $item) {
            $sum = DecimalMath::add($sum, $item->hitungSubtotal());
        }
        return $sum;
    }
}
