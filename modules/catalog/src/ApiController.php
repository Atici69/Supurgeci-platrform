<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/**
 * Katalog REST API v1. Yanıt biçimi:
 *   liste: {"data": [...], "meta": {"page":1,"per_page":50,"total":120,"pages":3}}
 *   tekil: {"data": {...}}
 *   hata:  {"error": {"code": "...", "message": "..."}}
 */
final class ApiController extends Controller
{
    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    public function index(Request $r): Response
    {
        return Response::json([
            'name' => 'Süpürgeci REST API', 'version' => 'v1',
            'auth' => 'Authorization: Bearer <anahtar> (Yönetim › API ve webhook)',
            'endpoints' => [
                'GET /api/v1/products?page=&per_page=&q=&category=&brand=&in_stock=1&updated_since=' => 'catalog:read',
                'GET /api/v1/products/{id}' => 'catalog:read',
                'GET /api/v1/categories' => 'catalog:read',
                'GET /api/v1/brands' => 'catalog:read',
                'POST /api/v1/products' => 'catalog:write',
                'PUT /api/v1/products/{id}' => 'catalog:write',
                'PATCH /api/v1/products/{id}/stock {"stock":5} veya {"delta":-1}' => 'catalog:write',
                'PATCH /api/v1/products/by-sku/{sku}/stock' => 'catalog:write',
            ],
            'webhook_events' => \Sp\Core\Api\Webhooks::PUBLIC_EVENTS,
        ]);
    }

    public function products(Request $r): Response
    {
        $f = ['sort' => 'yeni'];
        foreach (['q' => $r->str('q'), 'category' => $r->int('category'), 'brand' => $r->int('brand'), 'updated_since' => $r->str('updated_since')] as $k => $v) {
            if ($v !== '' && $v !== 0) {
                $f[$k] = $v;
            }
        }
        if ($r->str('in_stock') === '1') {
            $f['in_stock'] = true;
        }
        if ($r->str('include_inactive') === '1') {
            $f['active'] = null;
        }
        $res = $this->catalog()->query($f, $r->int('page', 1), $r->int('per_page', 50));
        return Response::json(['data' => array_map(fn($p) => $this->present($p), $res['rows']),
            'meta' => ['page' => $res['page'], 'per_page' => $res['per'], 'total' => $res['total'], 'pages' => $res['pages']]]);
    }

    public function product(Request $r): Response
    {
        $p = $this->catalog()->find((int) $r->param('id'));
        return $p ? Response::json(['data' => $this->present($p, true)]) : $this->notFound();
    }

    public function categories(Request $r): Response
    {
        return Response::json(['data' => array_values(array_map(fn($c) => [
            'id' => (int) $c['id'], 'parent_id' => (int) $c['parent_id'], 'name' => $c['name'], 'slug' => $c['slug'],
            'active' => (bool) $c['active'], 'url' => Catalog::categoryUrl($c),
        ], $this->catalog()->categories()))]);
    }

    public function brands(Request $r): Response
    {
        return Response::json(['data' => array_map(fn($b) => ['id' => (int) $b['id'], 'name' => $b['name'], 'slug' => $b['slug'], 'active' => (bool) $b['active']],
            $this->app->db()->all('SELECT * FROM brands ORDER BY name'))]);
    }

    public function createProduct(Request $r): Response
    {
        [$data, $errors] = $this->payload($r->json(), null);
        if ($errors) {
            return Response::json(['error' => ['code' => 'validation', 'message' => 'Geçersiz veri', 'fields' => $errors]], 422);
        }
        $id = $this->catalog()->save($data);
        return Response::json(['data' => $this->present((array) $this->catalog()->find($id), true)], 201);
    }

    public function updateProduct(Request $r): Response
    {
        $id = (int) $r->param('id');
        if (!$this->app->db()->value('SELECT id FROM products WHERE id = ?', [$id])) {
            return $this->notFound();
        }
        [$data, $errors] = $this->payload($r->json(), $id);
        if ($errors) {
            return Response::json(['error' => ['code' => 'validation', 'message' => 'Geçersiz veri', 'fields' => $errors]], 422);
        }
        $this->catalog()->save($data, $id);
        return Response::json(['data' => $this->present((array) $this->catalog()->find($id), true)]);
    }

    public function updateStock(Request $r): Response
    {
        return $this->stock((int) $r->param('id'), $r);
    }

    public function updateStockBySku(Request $r): Response
    {
        $sku = $r->param('sku');
        $id = (int) $this->app->db()->value('SELECT id FROM products WHERE sku = ?', [$sku]);
        if (!$id) {
            $v = $this->app->db()->first('SELECT id, product_id FROM product_variants WHERE sku = ?', [$sku]);
            if ($v) {
                return $this->stock((int) $v['product_id'], $r, (int) $v['id']);
            }
        }
        return $id ? $this->stock($id, $r) : $this->notFound();
    }

    private function stock(int $id, Request $r, ?int $variantId = null): Response
    {
        $row = $this->app->db()->first('SELECT id, stock FROM products WHERE id = ?', [$id]);
        if (!$row) {
            return $this->notFound();
        }
        $j = $r->json() ?: $r->post;
        if (isset($j['stock']) && is_numeric($j['stock'])) {
            $current = $variantId ? (int) $this->app->db()->value('SELECT stock FROM product_variants WHERE id = ?', [$variantId]) : (int) $row['stock'];
            $delta = (int) $j['stock'] - $current;
        } elseif (isset($j['delta']) && is_numeric($j['delta'])) {
            $delta = (int) $j['delta'];
        } else {
            return Response::json(['error' => ['code' => 'validation', 'message' => '"stock" veya "delta" gerekli.']], 422);
        }
        if (isset($j['price']) && is_numeric($j['price']) && (float) $j['price'] > 0) {
            $this->app->db()->query('UPDATE products SET price = ?, updated_at = ? WHERE id = ? AND price_locked = 0', [round((float) $j['price'], 2), $this->app->db()->now(), $id]);
        }
        if ($delta !== 0) {
            $this->catalog()->adjustStock($id, $delta, $variantId, 'api');
        }
        return Response::json(['data' => ['id' => $id, 'variant_id' => $variantId, 'stock' => (int) $this->app->db()->value('SELECT stock FROM products WHERE id = ?', [$id])]]);
    }

    /** @param array<string, mixed> $j @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function payload(array $j, ?int $id): array
    {
        $errors = [];
        if (!$id && trim((string) ($j['name'] ?? '')) === '') {
            $errors['name'] = 'zorunlu';
        }
        if (!$id && !isset($j['price'])) {
            $errors['price'] = 'zorunlu';
        }
        if (isset($j['price']) && (!is_numeric($j['price']) || (float) $j['price'] < 0)) {
            $errors['price'] = 'sayı olmalı';
        }
        if (!empty($j['sku']) && $this->app->db()->value('SELECT id FROM products WHERE sku = ? AND id != ?', [(string) $j['sku'], $id ?? 0])) {
            $errors['sku'] = 'başka üründe kullanılıyor';
        }
        $map = ['name', 'sku', 'barcode', 'model', 'short_description', 'description', 'price', 'compare_price', 'cost', 'vat_rate', 'stock',
            'track_stock', 'item_condition', 'warranty_months', 'weight', 'desi', 'active', 'featured', 'brand_id', 'category_id', 'seo_title', 'seo_description', 'specs', 'category_ids'];
        $data = array_intersect_key($j, array_flip($map));
        foreach (['price', 'compare_price', 'cost', 'weight', 'desi'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = round((float) $data[$k], 2);
            }
        }
        foreach (['stock', 'vat_rate', 'warranty_months', 'brand_id', 'category_id'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = (int) $data[$k];
            }
        }
        foreach (['active', 'featured', 'track_stock'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = $data[$k] ? 1 : 0;
            }
        }
        if (!$id) {
            $data += ['active' => 1, 'track_stock' => 1, 'vat_rate' => 20, 'stock' => 0];
        }
        return [$data, $errors];
    }

    /** @param array<string, mixed> $p @return array<string, mixed> */
    private function present(array $p, bool $full = false): array
    {
        $media = $this->app->container->get('media');
        $out = [
            'id' => (int) $p['id'], 'sku' => $p['sku'], 'barcode' => $p['barcode'], 'name' => $p['name'], 'slug' => $p['slug'],
            'url' => Catalog::productUrl($p), 'brand' => $p['brand_name'] ?? null, 'brand_id' => (int) $p['brand_id'], 'category_id' => (int) $p['category_id'],
            'price' => (float) $p['price'], 'compare_price' => (float) $p['compare_price'] ?: null, 'vat_rate' => (int) $p['vat_rate'],
            'stock' => (int) $p['stock'], 'in_stock' => Catalog::inStock($p), 'condition' => $p['item_condition'], 'active' => (bool) $p['active'],
            'image' => isset($p['image']) && $p['image'] ? $media->url($p['image'], 'large') : (isset($p['images'][0]) ? $media->url($p['images'][0]['path'], 'large') : null),
            'updated_at' => $p['updated_at'],
        ];
        if ($full) {
            $out += [
                'model' => $p['model'], 'short_description' => $p['short_description'], 'description' => $p['description'], 'specs' => $p['specs'],
                'images' => array_map(fn($i) => $media->url($i['path']), $p['images'] ?? []),
                'variants' => array_map(fn($v) => ['id' => (int) $v['id'], 'sku' => $v['sku'], 'title' => $v['title'], 'options' => $v['options'],
                    'price' => Catalog::price($p, $v), 'stock' => (int) $v['stock'], 'active' => (bool) $v['active']], $p['variants'] ?? []),
                'category_ids' => $p['category_ids'] ?? [], 'warranty_months' => (int) $p['warranty_months'],
            ];
        }
        return $out;
    }

    private function notFound(): Response
    {
        return Response::json(['error' => ['code' => 'not_found', 'message' => 'Kayıt bulunamadı.']], 404);
    }
}
