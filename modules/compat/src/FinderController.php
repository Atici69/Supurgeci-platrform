<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Vitrin: parça bulucu ve markaya göre yedek parça sayfaları. */
final class FinderController extends StoreController
{
    private function compat(): Compat
    {
        return $this->app->container->get('compat');
    }

    /** Bul düğmesi: /parca-bul?marka=roborock&model=s7 → /yedek-parca/roborock/s7 */
    public function find(Request $r): Response
    {
        $brand = $this->compat()->findBrand($r->str('marka'));
        if (!$brand) {
            return Response::redirect(url('/yedek-parca'));
        }
        $model = $r->str('model') !== '' ? $this->compat()->findModel((int) $brand['id'], $r->str('model')) : null;
        return Response::redirect($model ? Compat::modelUrl($brand, $model) : Compat::brandUrl($brand));
    }

    /** Tüm markaların resimli yedek parça kartları */
    public function brands(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $brands = array_map(function ($b) {
            $b['photos'] = $b['card_image'] ? [] : $this->compat()->cardPhotos((int) $b['id']);
            $b['model_names'] = array_column(array_slice($this->compat()->models((int) $b['id']), 0, 6), 'name');
            return $b;
        }, $this->compat()->brands());
        return $this->view('parts-brands', ['brands' => $brands, 'title' => 'Markaya göre yedek parça',
            'description' => 'Robot süpürge ve dikey süpürge yedek parçaları: markanı ve modelini seç, robotuna uyan fırça, filtre, paspas ve bataryaları gör.',
            'canonical' => url('/yedek-parca')]);
    }

    public function brand(Request $r): Response
    {
        $b = $this->compat()->findBrand($r->param('brand'));
        if (!$b) {
            throw new HttpException(404);
        }
        $ids = $this->compat()->productIdsForBrand((int) $b['id']);
        $title = $b['name'] . ' yedek parçaları';
        return $this->listing($r, ['ids' => $ids ?: [0], 'demote_categories' => $this->cleaningCategoryIds(), 'rank_categories' => $this->partRanks()], $title, Compat::brandUrl($b), [
            'chips' => $this->chips($b, null),
            'lead' => 'Robotunun modelini seçersen yalnızca ona uyan parçaları gösteririz.',
            'finder' => true,
            'breadcrumbs' => [['label' => 'Yedek parça', 'url' => url('/yedek-parca')], ['label' => $b['name'], 'url' => Compat::brandUrl($b)]],
        ]);
    }

    public function model(Request $r): Response
    {
        $b = $this->compat()->findBrand($r->param('brand'));
        $m = $b ? $this->compat()->findModel((int) $b['id'], $r->param('model')) : null;
        if (!$m) {
            throw new HttpException(404);
        }
        $ids = $this->compat()->productIdsForModel((int) $m['id']);
        $title = $b['name'] . ' ' . $m['name'] . ' uyumlu parçalar';
        return $this->listing($r, ['ids' => $ids ?: [0], 'demote_categories' => $this->cleaningCategoryIds(), 'rank_categories' => $this->partRanks()], $title, Compat::modelUrl($b, $m), [
            'chips' => $this->chips($b, (int) $m['id']),
            'finder' => true,
            'finder_selected' => [$b['slug'], $m['slug']],
            'description' => "$title: fırça, filtre, paspas, toz torbası ve batarya. Uymazsa ücretsiz değişim.",
            'breadcrumbs' => [['label' => 'Yedek parça', 'url' => url('/yedek-parca')], ['label' => $b['name'], 'url' => Compat::brandUrl($b)],
                ['label' => $m['name'], 'url' => Compat::modelUrl($b, $m)]],
        ]);
    }

    /** Parça türleri vitrin sırasıyla: önce fırça, filtre, fan ve motor. @return list<int> */
    private function partRanks(): array
    {
        $layout = new \Sp\Modules\Catalog\CategoryLayout($this->app);
        return array_merge($layout->rankIds(\Sp\Modules\Catalog\CategoryLayout::ROBOT_PARTS), $layout->rankIds(\Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS));
    }

    /** @return list<array{label: string, url: string, active: bool}> */
    private function chips(array $b, ?int $activeId): array
    {
        $chips = [['label' => 'Tüm ' . $b['name'] . ' parçaları', 'url' => Compat::brandUrl($b), 'active' => $activeId === null]];
        foreach ($this->compat()->models((int) $b['id']) as $m) {
            $chips[] = ['label' => $m['name'], 'url' => Compat::modelUrl($b, $m), 'active' => (int) $m['id'] === $activeId];
        }
        return $chips;
    }
}
