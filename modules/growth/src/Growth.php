<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Satış artırıcı küçük özellikler: satıcıya sor, koleksiyonlar, sepet önerileri, sepetten çıkarılanlar,
 * ürün çöp kutusu, süreli pop-up, sadakat seviyeleri ve iade kargo kodu.
 */
final class Growth
{
    public function __construct(private App $app)
    {
    }

    private function db(): \Sp\Core\Database\Database
    {
        return $this->app->db();
    }

    /* ============================================================ satıcıya sor */

    /** @return string|null hata */
    public function ask(int $productId, string $name, string $email, string $question, ?array $customer, string $ip): ?string
    {
        $question = trim(strip_tags($question));
        $email = mb_strtolower(trim($customer['email'] ?? $email));
        $name = trim($customer ? trim($customer['first_name'] . ' ' . $customer['last_name']) : $name);
        if (mb_strlen($question) < 10 || mb_strlen($question) > 1000) {
            return 'Sorunuz 10 ile 1000 karakter arasında olmalı.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Cevabı gönderebilmemiz için geçerli bir e-posta adresi yazın.';
        }
        $p = $this->db()->first('SELECT id, name FROM products WHERE id = ? AND active = 1', [$productId]);
        if (!$p) {
            return 'Ürün bulunamadı.';
        }
        $db = $this->db();
        $db->insert('product_questions', ['product_id' => $productId, 'customer_id' => (int) ($customer['id'] ?? 0), 'name' => mb_substr($name !== '' ? $name : 'Ziyaretçi', 0, 80),
            'email' => mb_substr($email, 0, 190), 'question' => $question, 'answer' => '', 'public' => 1, 'status' => 'new', 'ip' => mb_substr($ip, 0, 45),
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        if ($to = setting('mail.admin_to') ?: setting('site.email')) {
            $this->mail($to, 'Yeni ürün sorusu: ' . $p['name'], 'question-admin', ['p' => $p, 'question' => $question, 'name' => $name, 'email' => $email]);
        }
        return null;
    }

    public function answer(int $id, string $answer, bool $public, bool $notify): void
    {
        $db = $this->db();
        $q = $db->first('SELECT q.*, p.name AS product_name, p.slug FROM product_questions q JOIN products p ON p.id = q.product_id WHERE q.id = ?', [$id]);
        if (!$q) {
            return;
        }
        $answer = trim($answer);
        $db->update('product_questions', ['answer' => mb_substr($answer, 0, 3000), 'public' => $public ? 1 : 0, 'status' => $answer === '' ? 'new' : 'answered',
            'answered_at' => $answer === '' ? null : $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        if ($notify && $answer !== '' && $q['answer'] === '') {
            $this->mail((string) $q['email'], 'Sorunuz cevaplandı: ' . $q['product_name'], 'question-answer', ['q' => $q, 'answer' => $answer]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function publicQuestions(int $productId): array
    {
        return $this->db()->all("SELECT name, question, answer, answered_at FROM product_questions WHERE product_id = ? AND status = 'answered' AND public = 1 ORDER BY answered_at DESC LIMIT 30", [$productId]);
    }

    /* ============================================================ koleksiyonlar */

    /** @param list<int> $productIds */
    public function saveCollection(string $name, string $slug, string $description, array $productIds, bool $active, int $id = 0): ?string
    {
        $db = $this->db();
        if (trim($name) === '') {
            return 'Koleksiyon adı gerekli.';
        }
        $slug = $this->app->container->get('catalog')->uniqueSlug('collections', slugify($slug !== '' ? $slug : $name, 'koleksiyon'), $id);
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        $db->transaction(function () use ($db, $name, $slug, $description, $ids, $active, &$id) {
            $row = ['name' => mb_substr(trim($name), 0, 160), 'slug' => $slug, 'description' => mb_substr(clean_html($description), 0, 5000), 'active' => $active ? 1 : 0, 'updated_at' => $db->now()];
            if ($id) {
                $db->update('collections', $row, ['id' => $id]);
                $db->delete('collection_products', ['collection_id' => $id]);
            } else {
                $id = $db->insert('collections', $row + ['sort' => 0, 'created_at' => $db->now()]);
            }
            foreach ($ids as $i => $pid) {
                $db->insert('collection_products', ['collection_id' => $id, 'product_id' => $pid, 'sort' => $i]);
            }
        });
        return null;
    }

    /** "SKU1, SKU2" ya da satır satır stok kodu/barkod listesini ürün numaralarına çevirir. @return list<int> */
    public function productIdsFromCodes(string $codes): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $codes) ?: [] as $c) {
            if (($c = trim($c)) !== '' && ($id = (int) $this->db()->value('SELECT id FROM products WHERE sku = ? OR barcode = ? ORDER BY id LIMIT 1', [$c, $c]))) {
                $out[] = $id;
            }
        }
        return array_values(array_unique($out));
    }

    /* ============================================================ sepet önerileri */

    /**
     * "Bununla birlikte alınanlar": aynı siparişlerde geçen ürünler, yoksa aynı kategorinin çok satanları;
     * parça bulucu açıksa sepetteki ürünle aynı modele uyan parçalar öne alınır.
     * @param list<int> $productIds
     * @return list<array<string, mixed>> Catalog::query satırları
     */
    public function recommendations(array $productIds, int $limit = 4): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds)));
        if (!$productIds) {
            return [];
        }
        $db = $this->db();
        $in = implode(',', $productIds);
        $score = [];
        foreach ($db->all("SELECT i2.product_id, COUNT(*) AS n FROM order_items i1 JOIN order_items i2 ON i2.order_id = i1.order_id AND i2.product_id NOT IN ($in)
            WHERE i1.product_id IN ($in) GROUP BY i2.product_id ORDER BY n DESC LIMIT 30") as $r) {
            $score[(int) $r['product_id']] = (int) $r['n'] * 10;
        }
        if ($db->tableExists('product_models')) {
            foreach ($db->all("SELECT f2.product_id, COUNT(*) AS n FROM product_models f1 JOIN product_models f2 ON f2.model_id = f1.model_id AND f2.product_id NOT IN ($in)
                WHERE f1.product_id IN ($in) GROUP BY f2.product_id ORDER BY n DESC LIMIT 30") as $r) {
                $score[(int) $r['product_id']] = ($score[(int) $r['product_id']] ?? 0) + (int) $r['n'] * 5;
            }
        }
        if (count($score) < $limit) {
            foreach ($db->all("SELECT p.id FROM products p WHERE p.active = 1 AND p.id NOT IN ($in) AND p.category_id IN (SELECT category_id FROM products WHERE id IN ($in))
                ORDER BY p.sold_count DESC, p.id DESC LIMIT 12") as $r) {
                $score[(int) $r['id']] = ($score[(int) $r['id']] ?? 0) + 1;
            }
        }
        if (!$score) {
            return [];
        }
        arsort($score);
        $rows = $this->app->container->get('catalog')->query(['ids' => array_slice(array_keys($score), 0, 24), 'in_stock' => true], 1, 24)['rows'];
        usort($rows, fn($a, $b) => ($score[(int) $b['id']] ?? 0) <=> ($score[(int) $a['id']] ?? 0));
        return array_slice($rows, 0, $limit);
    }

    /** Sepetten çıkarılan son ürünler (oturumda, en fazla 6). */
    public function rememberRemoved(int $productId): void
    {
        $s = $this->app->session();
        $list = array_values(array_filter(array_map('intval', (array) ($s->get('growth.removed') ?? [])), fn($i) => $i !== $productId));
        array_unshift($list, $productId);
        $s->set('growth.removed', array_slice($list, 0, 6));
    }

    /** @param list<int> $exclude sepette olanlar @return list<array<string, mixed>> */
    public function removed(array $exclude): array
    {
        $ids = array_values(array_diff(array_map('intval', (array) ($this->app->session()->get('growth.removed') ?? [])), $exclude));
        if (!$ids) {
            return [];
        }
        $rows = $this->app->container->get('catalog')->query(['ids' => $ids], 1, 6)['rows'];
        usort($rows, fn($a, $b) => array_search((int) $a['id'], $ids, true) <=> array_search((int) $b['id'], $ids, true));
        return $rows;
    }

    /** @param list<int> $exclude @return list<array<string, mixed>> */
    public function favorites(int $customerId, array $exclude): array
    {
        if (!$customerId) {
            return [];
        }
        $ids = array_values(array_diff(array_map('intval', array_column($this->db()->all('SELECT product_id FROM favorites WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$customerId]), 'product_id')), $exclude));
        return $ids ? array_slice($this->app->container->get('catalog')->query(['ids' => $ids, 'in_stock' => true], 1, 8)['rows'], 0, 4) : [];
    }

    /* ============================================================ çöp kutusu */

    /** @param array<string, list<array<string, mixed>>> $snapshot */
    public function trash(int $productId, array $snapshot): void
    {
        $p = $snapshot['products'][0] ?? null;
        if (!$p) {
            return;
        }
        $db = $this->db();
        $db->insert('product_trash', ['product_id' => $productId, 'name' => mb_substr((string) $p['name'], 0, 255), 'sku' => mb_substr((string) $p['sku'], 0, 80),
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'user_id' => (int) ($this->app->auth()->id() ?? 0), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
    }

    /** Silinen ürünü bütün bağlı satırlarıyla, aynı numarayla geri getirir. @return string|null hata */
    public function restore(int $trashId): ?string
    {
        $db = $this->db();
        $t = $db->first('SELECT * FROM product_trash WHERE id = ?', [$trashId]);
        if (!$t) {
            return 'Kayıt bulunamadı.';
        }
        $snap = json_decode((string) $t['snapshot'], true);
        $p = $snap['products'][0] ?? null;
        if (!is_array($p)) {
            return 'Kayıt okunamadı.';
        }
        if ($db->value('SELECT id FROM products WHERE id = ?', [$p['id']])) {
            return 'Bu ürün zaten geri getirilmiş.';
        }
        if ($db->value('SELECT id FROM products WHERE sku = ?', [$p['sku']])) {
            return 'Aynı stok koduyla (' . $p['sku'] . ') başka bir ürün var. Önce onun stok kodunu değiştirin.';
        }
        if ($db->value('SELECT id FROM products WHERE slug = ?', [$p['slug']])) {
            $p['slug'] = $this->app->container->get('catalog')->uniqueSlug('products', (string) $p['slug']);
        }
        $snap['products'][0] = $p;
        $db->transaction(function () use ($db, $snap, $trashId) {
            foreach (['products', 'product_categories', 'product_images', 'product_options', 'product_variants'] as $table) {
                foreach ((array) ($snap[$table] ?? []) as $row) {
                    if ($table === 'product_images' && !$db->value('SELECT id FROM media WHERE id = ?', [(int) $row['media_id']])) {
                        continue;   // görsel dosyası bu arada silinmişse atla
                    }
                    $db->insert($table, $row);
                }
            }
            $db->delete('product_trash', ['id' => $trashId]);
        });
        Activity::log('product.restored', 'products', (int) $p['id'], ['name' => $p['name']]);
        $this->app->events()->dispatch('product.updated', ['id' => (int) $p['id'], 'reason' => 'restored']);
        return null;
    }

    /** 30 günden eski çöp kayıtlarını siler (ayar: growth.trash_days). */
    public function purgeTrash(): int
    {
        $days = max(1, (int) setting('growth.trash_days', '30'));
        $st = $this->db()->query('DELETE FROM product_trash WHERE created_at < ?', [date('Y-m-d H:i:s', time() - $days * 86400)]);
        return $st->rowCount();
    }

    /* ============================================================ pop-up */

    /** @return array<string, mixed>|null bu sayfada gösterilecek pop-up */
    public function popupFor(string $path): ?array
    {
        $type = $path === '/' ? 'home' : (str_starts_with($path, '/urun/') ? 'product' : ($path === '/sepet' ? 'cart' : 'other'));
        if (in_array($type, ['other'], true) && (str_starts_with($path, '/odeme') || str_starts_with($path, '/hesabim'))) {
            return null;   // ödeme ve hesap sayfalarında rahatsız etmesin
        }
        $now = date('Y-m-d H:i:s');
        return $this->db()->first("SELECT * FROM popups WHERE active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at > ?)
            AND (pages = 'all' OR pages = ?) ORDER BY id DESC LIMIT 1", [$now, $now, $type]);
    }

    /* ============================================================ sadakat */

    /** @return list<array{name: string, min: float, multiplier: float}> küçükten büyüğe */
    public static function tiers(): array
    {
        $raw = json_decode(setting('growth.tiers', ''), true);
        if (!is_array($raw) || !$raw) {
            $raw = [['name' => 'Bronz', 'min' => 0, 'multiplier' => 1], ['name' => 'Gümüş', 'min' => 5000, 'multiplier' => 1.5], ['name' => 'Altın', 'min' => 15000, 'multiplier' => 2]];
        }
        $out = [];
        foreach ($raw as $t) {
            if (!empty($t['name'])) {
                $out[] = ['name' => (string) $t['name'], 'min' => max(0.0, (float) $t['min']), 'multiplier' => max(0.0, (float) $t['multiplier'])];
            }
        }
        usort($out, fn($a, $b) => $a['min'] <=> $b['min']);
        return $out;
    }

    /** Son 12 ayda teslim edilen siparişlerin toplamına göre seviye. @return array{name: string, min: float, multiplier: float, spent: float, next: array<string, mixed>|null} */
    public function tierFor(int $customerId): array
    {
        $spent = (float) $this->db()->value("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE customer_id = ? AND status IN ('delivered', 'shipped', 'processing', 'completed') AND created_at >= ?",
            [$customerId, date('Y-m-d H:i:s', time() - 365 * 86400)]);
        $tiers = self::tiers();
        $cur = $tiers[0] ?? ['name' => '', 'min' => 0.0, 'multiplier' => 1.0];
        $next = null;
        foreach ($tiers as $t) {
            if ($spent >= $t['min']) {
                $cur = $t;
            } elseif (!$next) {
                $next = $t;
            }
        }
        return $cur + ['spent' => round($spent, 2), 'next' => $next];
    }

    /** İlk sipariş ve doğum günü bonusları (puan). */
    public function bonuses(int $customerId, int $orderId): void
    {
        if (!$customerId || setting('shop.points_enabled', '1') !== '1') {
            return;
        }
        $db = $this->db();
        $customers = $this->app->container->get('customers');
        $first = (int) setting('growth.first_order_bonus', '0');
        if ($first > 0 && (int) $db->value("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status NOT IN ('cancelled', 'refunded', 'pending')", [$customerId]) === 1
            && !$db->value("SELECT id FROM customer_points WHERE customer_id = ? AND note = 'İlk sipariş hediyesi'", [$customerId])) {
            $customers->addPoints($customerId, $first, 'İlk sipariş hediyesi', $orderId);
        }
    }

    /** Doğum günü bonusu: günlük görev, yılda bir. */
    public function birthdays(): int
    {
        $bonus = (int) setting('growth.birthday_bonus', '0');
        if ($bonus <= 0 || setting('shop.points_enabled', '1') !== '1') {
            return 0;
        }
        $db = $this->db();
        $n = 0;
        $year = (int) date('Y');
        foreach ($db->all('SELECT id, email, first_name, birth_date FROM customers WHERE birth_date IS NOT NULL AND active = 1 AND birthday_bonus_year < ?', [$year]) as $c) {
            if (substr((string) $c['birth_date'], 5, 5) !== date('m-d')) {
                continue;
            }
            $this->app->container->get('customers')->addPoints((int) $c['id'], $bonus, 'Doğum günü hediyesi');
            $db->update('customers', ['birthday_bonus_year' => $year], ['id' => $c['id']]);
            $this->mail((string) $c['email'], 'Doğum gününüz kutlu olsun', 'birthday', ['c' => $c, 'bonus' => $bonus]);
            $n++;
        }
        return $n;
    }

    /* ============================================================ iade kargo kodu */

    /** @param array<string, mixed> $p return.updated olayı */
    public function returnUpdated(array $p): void
    {
        $db = $this->db();
        $in = (array) ($p['input'] ?? []);
        $code = mb_substr(trim((string) ($in['return_code'] ?? '')), 0, 80);
        $carrier = mb_substr(trim((string) ($in['return_carrier'] ?? '')), 0, 30);
        $row = $db->first('SELECT * FROM return_requests WHERE id = ?', [(int) $p['id']]);
        if (!$row) {
            return;
        }
        if ($code === '' && $p['to'] === 'approved' && (string) $row['return_code'] === '') {
            $code = $this->autoReturnCode($row, $carrier);
        }
        if ($code === '' || $code === (string) $row['return_code']) {
            if ($carrier !== '' && $carrier !== (string) $row['return_carrier']) {
                $db->update('return_requests', ['return_carrier' => $carrier], ['id' => $row['id']]);
            }
            return;
        }
        $db->update('return_requests', ['return_code' => $code, 'return_carrier' => $carrier], ['id' => $row['id']]);
        $rr = (array) $p['request'];
        $this->mail((string) $rr['email'], 'Ücretsiz gönderim için kargo kodunuz', 'return-code', ['rr' => $rr, 'code' => $code, 'carrier' => $this->carrierName($carrier),
            'url' => url('/siparis/' . $rr['track_token'])]);
    }

    /** Kargo firmasının bağlantısı iade kodu üretebiliyorsa kullanır; değilse boş döner (kod panelden girilir). */
    private function autoReturnCode(array $row, string $carrier): string
    {
        if (!$this->app->container->has('shipments')) {
            return '';
        }
        $ship = $this->app->container->get('shipments');
        $code = $carrier !== '' ? $carrier : (string) setting('shipping.auto_carrier');
        $provider = $code !== '' && method_exists($ship, 'provider') ? $ship->provider($code) : null;
        if (!$provider || !method_exists($provider, 'returnCode') || !$ship->active($code)) {
            return '';
        }
        try {
            return (string) $provider->returnCode($this->app, $row, $ship->config($code));
        } catch (\Throwable $e) {
            $this->app->logger()->warning('İade kodu alınamadı: ' . $e->getMessage());
            return '';
        }
    }

    /** @return array<string, string> */
    public static function carriers(): array
    {
        return class_exists(\Sp\Modules\Shipping\Module::class) ? \Sp\Modules\Shipping\Module::CARRIERS : [];
    }

    public function carrierName(string $code): string
    {
        return (string) (self::carriers()[$code] ?? $code);
    }

    /* ============================================================ e-posta */

    /** @param array<string, mixed> $data */
    public function mail(string $to, string $subject, string $template, array $data = []): bool
    {
        try {
            $view = $this->app->view();
            $body = $view->render('growth::mail/' . $template, $data + ['subject' => $subject]);
            $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
            return $this->app->mailer()->send($to, $subject, $html);
        } catch (\Throwable $e) {
            $this->app->logger()->error('E-posta hazırlanamadı: ' . $e->getMessage());
            return false;
        }
    }
}
