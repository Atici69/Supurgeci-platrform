<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

use Sp\Core\App;

/** Döviz kurları: TCMB günlük satış kuru (otomatik) ya da elle girilen kur. Elle girilen kur önceliklidir. */
final class Currency
{
    /** @return array<string, float> */
    public static function rates(App $app): array
    {
        $out = [];
        foreach (['USD', 'EUR', 'GBP'] as $c) {
            $manual = (float) str_replace(',', '.', setting('import.rate.' . strtolower($c)));
            $auto = (float) setting('import.tcmb.' . strtolower($c));
            if ($manual > 0 || $auto > 0) {
                $out[$c] = $manual > 0 ? $manual : $auto;
            }
        }
        return $out;
    }

    /** TCMB today.xml'den efektif olmayan döviz satış kurlarını al. */
    public static function refresh(App $app): bool
    {
        $r = $app->http()->request('GET', 'https://www.tcmb.gov.tr/kurlar/today.xml', ['Accept' => 'application/xml']);
        if ($r['status'] !== 200 || !str_contains($r['body'], 'Currency')) {
            $app->logger()->log('warning', 'TCMB kurları alınamadı', ['http' => $r['status']], 'import');
            return false;
        }
        $ok = false;
        foreach (['USD', 'EUR', 'GBP'] as $c) {
            if (preg_match('~<Currency[^>]*CurrencyCode="' . $c . '"[^>]*>.*?<ForexSelling>([\d.]+)</ForexSelling>~s', $r['body'], $m) && (float) $m[1] > 0) {
                $app->settings()->set('import.tcmb.' . strtolower($c), $m[1]);
                $ok = true;
            }
        }
        if ($ok) {
            $app->settings()->set('import.tcmb.updated_at', date('Y-m-d H:i'));
        }
        return $ok;
    }
}
