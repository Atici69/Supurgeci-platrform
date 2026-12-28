<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Catalog\CategoryLayout;
use Sp\Modules\Storefront\StoreController;

/** Vitrin: parça asistanı (sohbet kutusu, kendi sayfası ve sonuç listesi). */
final class AssistantController extends StoreController
{
    private function assistant(): Assistant
    {
        return $this->app->container->get('compat.assistant');
    }

    /** Sohbet kutusunun sorusu: JSON cevap. */
    public function ask(Request $r): Response
    {
        if (setting('compat.assistant', '1') !== '1') {
            return Response::json(['ok' => false, 'text' => 'Parça asistanı şu an kapalı.'], 404);
        }
        return Response::json(['ok' => true] + $this->answer($r->str('q'), ['b' => $r->int('b'), 'm' => $r->str('m')]));
    }

    /** /parca-asistani: JavaScript olmadan da çalışan sayfa (?q= ile cevap sunucuda hazırlanır). */
    public function page(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        if (setting('compat.assistant', '1') !== '1') {
            throw new HttpException(404);
        }
        $q = mb_substr(trim($r->str('q')), 0, 200);
        return $this->view('assistant', [
            'title' => 'Parça asistanı: robotunuza uyan parçayı bulun',
            'description' => 'Robot süpürgenizin markasını ve modelini yazın, uyumlu fırça, filtre, mop, batarya ve diğer parçaları hemen görün.',
            'canonical' => url('/parca-asistani'),
            'noindex' => $q !== '',
            'q' => $q,
            'answer' => $q !== '' ? $this->answer($q, ['b' => $r->int('b'), 'm' => $r->str('m')]) : null,
            'endpoint' => url('/parca-asistani/sor'),
        ]);
    }

    /** Asistanın "Tümünü gör" bağlantısı: modele (ve parça türüne) uyan tüm ürünler. */
    public function list(Request $r): Response
    {
        $a = $this->assistant();
        $b = $r->int('b');
        $m = $r->str('m');
        $t = $r->str('t');
        $part = isset(Assistant::PARTS[$t]) ? $t : null;
        $label = $a->label($b, $m);
        if ($label === '') {
            throw new HttpException(404);
        }
        $res = $a->products($b, $m, $part);
        $title = $label . ' uyumlu ' . ($part ? tr_lower(Assistant::PARTS[$part][0]) : 'parçalar');
        $url = url('/parca-asistani/liste?b=' . $b . '&m=' . rawurlencode($m) . ($part ? '&t=' . $part : ''));
        return $this->listing($r, ['ids' => $res['ids'] ?: [0], 'rank_categories' => $this->partRanks()], $title, $url, [
            'noindex' => true,
            'lead' => 'Liste, ürün adlarındaki model bilgisine göre hazırlandı. Emin olamazsanız sipariş öncesi bize yazın.',
            'breadcrumbs' => [['label' => 'Parça asistanı', 'url' => url('/parca-asistani')], ['label' => $title, 'url' => $url]],
        ]);
    }

    /** @return list<int> */
    private function partRanks(): array
    {
        $layout = new CategoryLayout($this->app);
        return array_merge($layout->rankIds(CategoryLayout::ROBOT_PARTS), $layout->rankIds(CategoryLayout::DIKEY_PARTS));
    }

    /**
     * @param array{b?: int, m?: string} $ctx
     * @return array{text: string, products: list<array<string, mixed>>, chips: list<array{label: string, q: string}>, more: ?array{label: string, url: string}, ctx: ?array{b: int, m: string}, help: ?string}
     */
    public function answer(string $q, array $ctx = []): array
    {
        $q = mb_substr(trim(strip_tags($q)), 0, 200);
        $a = $this->assistant();
        $res = $a->resolve($q, $ctx);
        // kurallar modeli bulamazsa ve yönetici açtıysa yapay zeka yalnızca marka/model/parça ayıklar, sonra kurallar tekrar çalışır
        if (!in_array($res['status'], ['found', 'choose_model', 'choose_brand'], true) && mb_strlen($q) >= 4 && setting('compat.assistant_ai', '0') === '1'
            && $this->app->container->has('ai.writer') && $this->app->container->get('ai.writer')->configured()) {
            $x = $this->app->container->get('ai.writer')->partQuery($q);
            if ($x && ($x['model'] !== '' || $x['brand'] !== '')) {
                $res2 = $a->resolve(trim($x['brand'] . ' ' . $x['model'] . ' ' . $x['part']), $ctx);
                if ($res2['status'] === 'found' || in_array($res2['status'], ['choose_model', 'choose_brand'], true) || ($res['status'] === 'none' && $res2['status'] !== 'none')) {
                    $res = $res2;
                }
            }
        }
        $wa = $this->app->container->get('storefront')->whatsappLink('Merhaba, robotumun modeli: ' . $q . '. Uygun parçayı bulmama yardım eder misiniz?');
        $out = ['text' => '', 'products' => [], 'chips' => [], 'more' => null, 'ctx' => null, 'help' => $wa ?: null];
        $partLabel = fn(?string $p) => $p ? tr_lower(Assistant::PARTS[$p][0]) : '';

        switch ($res['status']) {
            case 'found':
                $b = (int) $res['brand'];
                $m = (string) $res['model'];
                $label = $a->label($b, $m);
                $p = $a->products($b, $m, $res['part']);
                $out['ctx'] = ['b' => $b, 'm' => $m];
                $ids = $p['ids'];
                if ($res['part'] && !$ids) {
                    $out['text'] = "$label için " . $partLabel($res['part']) . ' bulamadım. Bu modele uyan diğer parçalar şunlar:';
                    $ids = $p['all'];
                    $listPart = null;
                } else {
                    $n = count($ids);
                    $out['text'] = $res['part'] ? "$label ile uyumlu $n " . $partLabel($res['part']) . ' buldum.' : "$label ile uyumlu $n parça buldum. Parça türünü seçerseniz listeyi daraltırım.";
                    $listPart = $res['part'];
                }
                $out['products'] = $this->cards($ids, 6);
                if (count($ids) > 6) {
                    $url = $listPart === null ? ($a->modelPageUrl($b, $m) ?? url('/parca-asistani/liste?b=' . $b . '&m=' . rawurlencode($m)))
                        : url('/parca-asistani/liste?b=' . $b . '&m=' . rawurlencode($m) . '&t=' . $listPart);
                    $out['more'] = ['label' => 'Tümünü gör (' . count($ids) . ')', 'url' => $url];
                }
                foreach ($p['types'] as $k => $n) {
                    if ($k !== $res['part']) {
                        $out['chips'][] = ['label' => Assistant::PARTS[$k][0], 'q' => $label . ' ' . tr_lower(Assistant::PARTS[$k][0])];
                    }
                }
                $out['chips'] = array_slice($out['chips'], 0, 6);
                // "S7" yazıldı ama "S7 MaxV" de varsa: benzer modeller
                foreach (array_slice($res['options'], 0, 4) as $o) {
                    $out['chips'][] = ['label' => $a->label($o['b'], $o['m']) . ' mi?', 'q' => trim($a->label($o['b'], $o['m']) . ' ' . $partLabel($res['part']))];
                }
                break;
            case 'choose_model':
            case 'choose_brand':
                $out['text'] = $res['status'] === 'choose_brand' ? 'Bu model birden fazla markada var. Robotunuz hangisi?' : 'Birkaç model buldum. Robotunuz hangisi?';
                foreach ($res['options'] as $o) {
                    $out['chips'][] = ['label' => $a->label($o['b'], $o['m']), 'q' => trim($a->label($o['b'], $o['m']) . ' ' . $partLabel($res['part']))];
                }
                break;
            case 'brand_only':
                $b = (int) $res['brand'];
                $name = $a->brandName($b);
                $out['text'] = !empty($res['unknown'])
                    ? "$name modelleri arasında \"" . $res['unknown'] . "\" bulamadım. Model adını cihazın altındaki etikette görebilirsiniz. En çok parçası olan modeller:"
                    : "$name robotunuzun modeli ne? Modeli yazarsanız ya da aşağıdan seçerseniz uyan parçaları gösteririm.";
                foreach ($a->topModels($b, 12) as $mk) {
                    $out['chips'][] = ['label' => $a->label($b, $mk), 'q' => trim($a->label($b, $mk) . ' ' . $partLabel($res['part']))];
                }
                break;
            default:
                $out['text'] = $res['status'] === 'part_only'
                    ? 'Hangi robot için ' . $partLabel($res['part']) . ' arıyorsunuz? Marka ve modeli yazar mısınız? Örneğin: Roborock S7.'
                    : 'Robotunuzun markasını ve modelini yazar mısınız? Örneğin: "Roborock S7 yan fırça" ya da "Dreame L10s filtre".';
                $idx = $a->index();
                uasort($idx, fn($x, $y) => count($y['models']) <=> count($x['models']));
                foreach (array_slice($idx, 0, 8, true) as $bid => $b) {
                    $out['chips'][] = ['label' => $b['name'], 'q' => trim($b['name'] . ' ' . $partLabel($res['part']))];
                }
        }
        return $out;
    }

    /** Ürün kartı verisi: stokta olanlar önce, önerilen parça sırasıyla. @param list<int> $ids @return list<array<string, mixed>> */
    private function cards(array $ids, int $limit): array
    {
        if (!$ids) {
            return [];
        }
        $rows = $this->catalog()->query(['ids' => $ids, 'rank_categories' => $this->partRanks(), 'demote_categories' => $this->cleaningCategoryIds(), 'in_stock' => true], 1, $limit)['rows'];
        if (count($rows) < $limit) {
            $seen = array_map(fn($p) => (int) $p['id'], $rows);
            $more = $this->catalog()->query(['ids' => array_values(array_diff($ids, $seen)) ?: [0], 'rank_categories' => $this->partRanks()], 1, $limit - count($rows))['rows'];
            $rows = array_merge($rows, $more);
        }
        $store = $this->app->container->get('storefront');
        $variants = [];
        $pids = array_map(fn($p) => (int) $p['id'], $rows);
        if ($pids && $this->app->db()->tableExists('product_variants')) {
            foreach ($this->app->db()->all('SELECT DISTINCT product_id FROM product_variants WHERE active = 1 AND product_id IN (' . implode(',', $pids) . ')') as $v) {
                $variants[(int) $v['product_id']] = true;
            }
        }
        return array_map(function ($p) use ($store, $variants) {
            $disc = Catalog::discountPercent($p);
            return [
                'id' => (int) $p['id'],
                'name' => (string) $p['name'],
                'url' => Catalog::productUrl($p),
                'image' => $p['image'] ? $store->productImg($p['image'], 'medium') : null,
                'price' => money($p['price']),
                'old_price' => $disc ? money(Catalog::comparePrice($p)) : null,
                'in_stock' => Catalog::inStock($p),
                'options' => isset($variants[(int) $p['id']]),
            ];
        }, $rows);
    }
}
