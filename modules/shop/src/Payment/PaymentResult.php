<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Payment;

/** Sağlayıcıdan gelen ödeme sonucu (doğrulanmış). */
final class PaymentResult
{
    /** @param array<string, mixed> $data saklanacak özet (kart numarası içermez) */
    public function __construct(
        public readonly string $orderNumber,
        public readonly bool $success,
        public readonly string $ref = '',
        public readonly float $amount = 0.0,
        public readonly string $message = '',
        public readonly array $data = [],
        public readonly string $responseBody = 'OK',
        public readonly int $installments = 1,
    ) {
    }
}
