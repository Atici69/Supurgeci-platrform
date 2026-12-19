<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice;

/**
 * Siparişten entegratörden bağımsız fatura verisi üretir. Sitedeki fiyatlar KDV dahildir; satırlar KDV hariç birim fiyat,
 * KDV tutarı ve toplamla verilir. İndirim satırlara oranla dağıtılır; kargo ayrı satırdır. Yuvarlama farkı son satıra yazılır,
 * böylece fatura toplamı sipariş toplamıyla kuruşu kuruşuna aynı olur.
 */
final class InvoiceData
{
    /** @return array<string, mixed> */
    public static function fromOrder(array $o, array $items, int $shippingVat = 20): array
    {
        $bill = is_array($o['billing_address']) ? $o['billing_address'] : (array) json_decode((string) $o['billing_address'], true);
        $ship = is_array($o['shipping_address']) ? $o['shipping_address'] : (array) json_decode((string) $o['shipping_address'], true);
        $bill = $bill ?: $ship;
        $corporate = ($bill['invoice_type'] ?? '') === 'corporate' && strlen((string) ($bill['tax_number'] ?? '')) >= 10;
        $gross = 0.0;
        foreach ($items as $i) {
            $gross += (float) $i['line_total'];
        }
        $discount = (float) $o["discount_total"] + (int) ($o["points_used"] ?? 0);   // kupon indirimi + kullanılan puan (1 puan = 1 TL)
        $ratio = $gross > 0 ? max(0.0, ($gross - $discount) / $gross) : 1.0;
        $lines = [];
        foreach ($items as $i) {
            $rate = max(0, (int) $i['vat_rate']);
            $total = round((float) $i['line_total'] * $ratio, 2);
            $lines[] = self::line(trim($i['name'] . ($i['variant_label'] !== '' ? ' - ' . $i['variant_label'] : '')), (string) $i['sku'], (int) $i['qty'], $total, $rate);
        }
        if ((float) $o['shipping_total'] > 0) {
            $lines[] = self::line('Kargo bedeli', 'KARGO', 1, round((float) $o['shipping_total'], 2), $shippingVat);
        }
        if ((float) ($o['fee_total'] ?? 0) > 0) {
            $lines[] = self::line('Hizmet bedeli', 'HIZMET', 1, round((float) $o['fee_total'], 2), 20);
        }
        // kuruş farkını son satıra yansıt
        $sum = array_sum(array_column($lines, 'total'));
        $diff = round((float) $o['grand_total'] - $sum, 2);
        if ($lines && abs($diff) > 0 && abs($diff) < 1) {
            $last = array_pop($lines);
            $lines[] = self::line($last['name'], $last['code'], $last['qty'], round($last['total'] + $diff, 2), $last['vat_rate']);
        }
        $vatGroups = [];
        foreach ($lines as $l) {
            $vatGroups[$l['vat_rate']] ??= ['rate' => $l['vat_rate'], 'base' => 0.0, 'vat' => 0.0];
            $vatGroups[$l['vat_rate']]['base'] = round($vatGroups[$l['vat_rate']]['base'] + $l['net'], 2);
            $vatGroups[$l['vat_rate']]['vat'] = round($vatGroups[$l['vat_rate']]['vat'] + $l['vat'], 2);
        }
        return [
            'order_number' => (string) $o['number'], 'order_id' => (int) $o['id'], 'date' => date('Y-m-d'), 'currency' => (string) ($o['currency'] ?: 'TRY'),
            'kind' => $corporate ? 'e-fatura-adayi' : 'e-arsiv',   // kurumsal alıcı e-fatura mükellefi ise entegratör e-fatura keser
            'buyer' => [
                'type' => $corporate ? 'corporate' : 'individual',
                'name' => $corporate ? (string) $bill['company'] : (string) ($bill['full_name'] ?? $o['customer_name']),
                'tax_number' => $corporate ? (string) $bill['tax_number'] : '11111111111',   // bireysel alıcıda T.C. kimlik no istenmez: GİB'in genel no'su
                'tax_office' => $corporate ? (string) $bill['tax_office'] : '',
                'email' => (string) $o['email'], 'phone' => (string) ($bill['phone'] ?? $o['phone']),
                'address' => (string) ($bill['address'] ?? ''), 'district' => (string) ($bill['district'] ?? ''), 'city' => (string) ($bill['city'] ?? ''),
                'postcode' => (string) ($bill['postcode'] ?? ''), 'country' => 'Türkiye',
            ],
            'lines' => $lines, 'vat' => array_values($vatGroups),
            'net_total' => round(array_sum(array_column($lines, 'net')), 2), 'vat_total' => round(array_sum(array_column($lines, 'vat')), 2),
            'grand_total' => round(array_sum(array_column($lines, 'total')), 2),
            'payment' => ['method' => (string) $o['payment_method'], 'date' => (string) ($o['paid_at'] ?? ''), 'ref' => (string) $o['payment_ref']],
            'note' => 'Sipariş no: ' . $o['number'],
        ];
    }

    /** @return array<string, mixed> */
    private static function line(string $name, string $code, int $qty, float $total, int $rate): array
    {
        $net = round($total / (1 + $rate / 100), 2);
        return ['name' => mb_substr($name, 0, 250), 'code' => $code, 'qty' => max(1, $qty), 'unit_net' => round($net / max(1, $qty), 4),
            'net' => $net, 'vat_rate' => $rate, 'vat' => round($total - $net, 2), 'total' => $total];
    }
}
