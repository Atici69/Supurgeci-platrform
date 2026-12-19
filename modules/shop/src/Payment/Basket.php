<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Payment;

/**
 * Ödeme sağlayıcılarına gönderilecek sepet satırları. Satır toplamı sipariş tutarına kuruşu kuruşuna eşit olur:
 * indirim ve puan ürün satırlarına oranla dağıtılır, kargo ayrı satırdır.
 */
final class Basket
{
    /**
     * @param array<string, mixed> $order
     * @return list<array{id: string, name: string, price: float, qty: int, category: string, type: string}>
     */
    public static function lines(array $order): array
    {
        $grand = round((float) $order['grand_total'], 2);
        $shipping = round((float) $order['shipping_total'] + max(0, (float) $order['fee_total']), 2);
        $goods = max(0.0, round($grand - $shipping, 2));
        $subtotal = array_sum(array_map(fn($i) => (float) $i['line_total'], $order['items']));
        $out = [];
        $sum = 0.0;
        foreach ($order['items'] as $i) {
            $price = $subtotal > 0 ? round((float) $i['line_total'] * $goods / $subtotal, 2) : 0.0;
            if ($price <= 0) {
                continue;
            }
            $out[] = ['id' => (string) ($i['sku'] ?: 'P' . $i['product_id']), 'name' => mb_substr((string) $i['name'], 0, 120), 'price' => $price,
                'qty' => (int) $i['qty'], 'category' => 'Ürün', 'type' => 'PHYSICAL'];
            $sum += $price;
        }
        // yuvarlama farkını son ürün satırına ekle
        if ($out && abs($goods - $sum) >= 0.005) {
            $out[count($out) - 1]['price'] = round($out[count($out) - 1]['price'] + ($goods - $sum), 2);
        }
        if ($shipping > 0) {
            $out[] = ['id' => 'KARGO', 'name' => 'Kargo', 'price' => $shipping, 'qty' => 1, 'category' => 'Kargo', 'type' => 'VIRTUAL'];
        }
        return array_values(array_filter($out, fn($l) => $l['price'] > 0));
    }

    /** "12.50" biçimi (nokta ondalık) */
    public static function amount(float $v): string
    {
        return number_format(round($v, 2), 2, '.', '');
    }

    /** Ad soyadı ikiye ayır (sağlayıcılar ayrı ister) @return array{0: string, 1: string} */
    public static function splitName(string $full): array
    {
        $parts = preg_split('/\s+/u', trim($full)) ?: [''];
        $last = count($parts) > 1 ? array_pop($parts) : '-';
        return [implode(' ', $parts) ?: '-', $last];
    }

    /** +905xxxxxxxxx biçimi */
    public static function gsm(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);
        if (str_starts_with($d, '90')) {
            $d = substr($d, 2);
        }
        $d = ltrim($d, '0');
        return $d !== '' ? '+90' . $d : '';
    }
}
