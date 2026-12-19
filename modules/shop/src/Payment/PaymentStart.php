<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Payment;

/** Ödemeyi başlatmanın sonucu: yönlendirme, sayfaya gömülecek ödeme formu ya da çevrim dışı talimat. */
final class PaymentStart
{
    private function __construct(public readonly string $type, public readonly string $value = '', public readonly string $error = '')
    {
    }

    public static function redirect(string $url): self { return new self('redirect', $url); }
    /** Güvenilir sağlayıcının ödeme formu/iframe'i (yalnızca sağlayıcıdan gelen içerik) */
    public static function embed(string $html): self { return new self('embed', $html); }
    /** Çevrim dışı yöntemler: sipariş alınır, ödeme sonra */
    public static function offline(): self { return new self('offline'); }
    public static function failed(string $error): self { return new self('failed', '', $error); }
}
