<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos;

use Sp\Core\App;
use Sp\Modules\Bankpos\Gateways\BankGateway;
use Sp\Modules\Bankpos\Gateways\GarantiGateway;
use Sp\Modules\Bankpos\Gateways\NestPayGateway;
use Sp\Modules\Bankpos\Gateways\PendingGateway;

/**
 * Banka listesi ve ayarları. Ayar anahtarları: pay.bank.{kod}.{alan}; gizli alanlar şifreli saklanır.
 * Ödeme adresleri bankanın verdiği belgeyle panelden değiştirilebilir; buradakiler varsayılandır.
 */
final class Banks
{
    /** NestPay (EST) altyapısını kullanan bankalar: [ad, canlı 3D adresi] */
    public const NESTPAY = [
        'akbank' => ['Akbank', 'https://www.sanalakpos.com/fim/est3Dgate'],
        'isbank' => ['İş Bankası', 'https://sanalpos.isbank.com.tr/fim/est3Dgate'],
        'halkbank' => ['Halkbank', 'https://sanalpos.halkbank.com.tr/fim/est3Dgate'],
        'ziraat' => ['Ziraat Bankası', 'https://sanalpos2.ziraatbank.com.tr/fim/est3Dgate'],
        'teb' => ['TEB', 'https://sanalpos.teb.com.tr/fim/est3Dgate'],
    ];
    public const NESTPAY_TEST = 'https://entegrasyon.asseco-see.com.tr/fim/est3Dgate';

    /** Kendi altyapısı olan, bağlantısı bankanın belgesiyle tamamlanacak bankalar: [ad, altyapı] */
    public const PENDING = [
        'yapikredi' => ['Yapı Kredi', 'PosNet'],
        'kuveytturk' => ['Kuveyt Türk', 'Kuveyt Türk Sanal POS'],
        'vakifbank' => ['Vakıfbank', 'VPOS 7/24'],
        'denizbank' => ['Denizbank', 'InterVPOS'],
        'qnb' => ['QNB', 'PayFor'],
    ];

    private ?array $all = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, BankGateway> kod => ağ geçidi (kod, ödeme yöntemi kodu: bank_{kod}) */
    public function all(): array
    {
        if ($this->all === null) {
            $this->all = [];
            foreach (self::NESTPAY as $code => [$name, $gate]) {
                $this->all[$code] = new NestPayGateway($code, $name, $gate);
            }
            $this->all['garanti'] = new GarantiGateway();
            foreach (self::PENDING as $code => [$name, $infra]) {
                $this->all[$code] = new PendingGateway($code, $name, $infra);
            }
        }
        return $this->all;
    }

    public function get(string $code): ?BankGateway
    {
        return $this->all()[$code] ?? null;
    }

    /** Ödeme yöntemi koduna (bank_akbank) göre */
    public function byMethod(string $method): ?BankGateway
    {
        return str_starts_with($method, 'bank_') ? $this->get(substr($method, 5)) : null;
    }

    /** Bankanın kayıtlı ayarları (gizliler çözülmüş) */
    public static function config(App $app, BankGateway $g): array
    {
        $s = $app->settings();
        $out = [];
        foreach ($g->fields() as $f) {
            $k = 'pay.bank.' . $g->bank() . '.' . $f['key'];
            $out[$f['key']] = $f['type'] === 'secret' ? $s->secret($k) : $s->get($k, (string) ($f['default'] ?? ''));
        }
        foreach (['active', 'test_mode', 'max_installment', 'min_installment_amount', 'label'] as $k) {
            $out[$k] = $s->get('pay.bank.' . $g->bank() . '.' . $k);
        }
        return $out;
    }

    /**
     * Sepet tutarına göre sunulacak taksit sayıları. Taksitte vade farkı eklenmez (tutar değişmez);
     * banka komisyonu mağaza anlaşmasına göre mağazadan kesilir.
     * @return int[]
     */
    public static function installments(array $cfg, float $total): array
    {
        $max = max(1, min(12, (int) ($cfg['max_installment'] ?? 1)));
        $min = (float) str_replace(',', '.', (string) ($cfg['min_installment_amount'] ?? '0'));
        if ($max === 1 || ($min > 0 && $total < $min)) {
            return [1];
        }
        $out = [1];
        foreach ([2, 3, 4, 5, 6, 9, 12] as $n) {
            if ($n <= $max) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** Banka sipariş no'su: harf/rakam, her denemede tekil (SPG100245T12345678) */
    public static function oid(string $number): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $number) . 'T' . substr((string) time(), -6) . random_int(10, 99);
    }

    public static function numberFromOid(string $oid): string
    {
        return preg_match('/^([A-Za-z]+\d+)T\d+$/', $oid, $m) ? $m[1] : '';
    }

    /** Bankanın ödeme sayfasına giden, taksit seçimli formlar. $forms: [taksit => [alan => değer]] */
    public static function formsHtml(string $gate, array $forms, float $total, string $bankName): string
    {
        $h = '<div class="bank-pay"><p class="muted">Kart bilgilerinizi bir sonraki adımda <strong>' . e($bankName)
            . '</strong> güvenli ödeme sayfasında gireceksiniz. Kart bilgileriniz mağazamıza iletilmez.</p>';
        if (count($forms) > 1) {
            $h .= '<p><strong>Taksit seçin</strong></p>';
        }
        $h .= '<div class="bank-pay-options">';
        foreach ($forms as $n => $fields) {
            $h .= '<form method="post" action="' . e($gate) . '" class="bank-pay-form">';
            foreach ($fields as $k => $v) {
                $h .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
            }
            $label = $n === 1 ? 'Tek çekim: ' . money($total) : $n . ' taksit: ' . $n . ' × ' . money(round($total / $n, 2));
            $h .= '<button class="btn ' . ($n === 1 ? 'btn-primary' : '') . ' btn-block">' . e($label) . '</button></form>';
        }
        $h .= '</div>';
        if (count($forms) > 1) {
            $h .= '<p class="muted small">Taksitli ödemede toplam tutar değişmez. Taksit, kartınızın bankasının taksit programına bağlıdır.</p>';
        }
        return $h . '</div>';
    }
}
