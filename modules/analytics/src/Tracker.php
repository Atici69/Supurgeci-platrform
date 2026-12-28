<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\App;
use Sp\Core\Http\Request;

/**
 * Ziyaretleri ve ziyaret içindeki olayları (sayfa, ürün, sepet, favori, ödeme, sipariş) kaydeder.
 *
 * Kayıt yalnızca tarayıcıda sp_v çerezi varsa yapılır. Bu çerezi, ziyaretçi çerez çubuğunda "Kabul et" dediğinde
 * sitenin kendi betiği yazar (analytics.require_consent = 1, varsayılan). Onay istenmeyecek şekilde ayarlanırsa çerezi sunucu yazar.
 * IP adresi saklanmaz.
 */
final class Tracker
{
    public const COOKIE = 'sp_v';
    public const SESSION_MINUTES = 30;
    private const COUNTERS = ['page_view' => 'pageviews', 'view_item' => 'product_views', 'add_to_cart' => 'cart_adds', 'favorite_add' => 'favorites'];

    private ?Request $request = null;
    private ?string $visitor = null;
    private ?int $sessionId = null;
    private bool $isBot = false;
    /** Bu istekte açılan ürün sayfası (onay sonradan verilirse tarayıcı betiği geri gönderir). */
    public int $pageProduct = 0;

    public function __construct(private App $app)
    {
    }

    public function setRequest(Request $r): void
    {
        $this->request = $r;
        $this->sessionId = null;
        $this->pageProduct = 0;
        $v = (string) ($r->cookies[self::COOKIE] ?? '');
        $this->visitor = preg_match('/^[a-f0-9]{32}$/', $v) ? $v : null;
        $this->isBot = Classifier::isBot($r->header('User-Agent'));
    }

    public function request(): ?Request
    {
        return $this->request;
    }

    public static function enabled(): bool
    {
        return setting('analytics.enabled', '1') !== '0';
    }

    public static function requireConsent(): bool
    {
        return setting('analytics.require_consent', '1') !== '0';
    }

    /** Bu istek kaydedilebilir mi: modül açık, ziyaretçi kimliği var (onay verilmiş), bot değil, panel değil. */
    public function active(): bool
    {
        if (!self::enabled() || !$this->request || $this->isBot || $this->visitor === null) {
            return false;
        }
        $p = $this->request->path;
        if (str_starts_with($p, '/yonetim') || str_starts_with($p, '/api/') || str_starts_with($p, '/kurye/')) {
            return false;
        }
        // Panelde oturum açmış yönetici kendi gezintisiyle raporu şişirmesin
        if (setting('analytics.skip_admins', '1') !== '0' && $this->app->auth()->check()) {
            return false;
        }
        return true;
    }

    /** Onay istenmiyorsa (ayar) ziyaretçi kimliği çerezini sunucu yazar. */
    public function ensureVisitor(): void
    {
        if ($this->visitor !== null || self::requireConsent() || !$this->request || $this->isBot || !self::enabled()) {
            return;
        }
        $this->visitor = bin2hex(random_bytes(16));
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, $this->visitor, ['expires' => time() + 395 * 86400, 'path' => '/', 'secure' => $this->request->isSecure(), 'httponly' => false, 'samesite' => 'Lax']);
        }
    }

    /** Testler ve başlatma isteği için: ziyaretçi kimliğini dışarıdan ver. */
    public function useVisitor(string $id): void
    {
        $this->visitor = preg_match('/^[a-f0-9]{32}$/', $id) ? $id : null;
    }

    public function visitor(): ?string
    {
        return $this->visitor;
    }

    /**
     * Açık ziyareti döndürür; 30 dakikadan uzun ara verilmişse yenisini açar.
     * @param array{path?: string, ref?: string, url?: string} $landing tarayıcıdan gelen ilk sayfa bilgisi (onay sonradan verildiyse)
     */
    public function session(array $landing = []): ?int
    {
        if (!$this->active()) {
            return null;
        }
        if ($this->sessionId !== null) {
            return $this->sessionId;
        }
        $db = $this->app->db();
        $last = $db->first('SELECT id, last_seen_at FROM visitor_sessions WHERE visitor_id = ? ORDER BY id DESC LIMIT 1', [$this->visitor]);
        if ($last && strtotime((string) $last['last_seen_at']) >= time() - self::SESSION_MINUTES * 60) {
            return $this->sessionId = (int) $last['id'];
        }
        $r = $this->request;
        $query = $r->query;
        $path = $r->path;
        $referrer = $r->header('Referer');
        if (!empty($landing['url'])) {
            parse_str((string) parse_url((string) $landing['url'], PHP_URL_QUERY), $query);
            $path = (string) (parse_url((string) $landing['url'], PHP_URL_PATH) ?: '/');
        }
        if (array_key_exists('ref', $landing)) {
            $referrer = (string) $landing['ref'];
        }
        $ua = $r->header('User-Agent');
        $src = Classifier::source($referrer, $query, (string) parse_url((string) $this->app->config->get('app.url'), PHP_URL_HOST) ?: $r->header('Host'), $ua);
        $dev = Classifier::userAgent($ua);
        $geo = (new GeoIp($this->app))->locate($r);
        $now = $db->now();
        return $this->sessionId = $db->insert('visitor_sessions', [
            'visitor_id' => $this->visitor, 'customer_id' => $this->customerId(), 'started_at' => $now, 'last_seen_at' => $now,
            'landing_path' => self::cut($path), 'exit_path' => self::cut($path), 'referrer_host' => $src['referrer_host'],
            'source' => mb_substr($src['source'], 0, 60), 'medium' => mb_substr($src['medium'], 0, 30), 'campaign' => $src['campaign'], 'term' => $src['term'],
            'device' => $dev['device'], 'os' => $dev['os'], 'browser' => $dev['browser'],
            'country' => $geo['country'], 'region' => $geo['region'], 'city' => $geo['city'],
            'is_new' => $last ? 0 : 1, 'pageviews' => 0, 'product_views' => 0, 'cart_adds' => 0, 'favorites' => 0, 'checkout' => 0, 'order_id' => 0, 'revenue' => 0,
        ]);
    }

    /**
     * Ziyarete olay ekler.
     * @param array{path?: string, product_id?: int, qty?: int, value?: float, meta?: string} $d
     */
    public function event(string $type, array $d = []): void
    {
        $sid = $this->session();
        if ($sid === null) {
            return;
        }
        $this->eventFor($sid, $type, $d);
    }

    /** @param array{path?: string, product_id?: int, qty?: int, value?: float, meta?: string} $d */
    public function eventFor(int $sid, string $type, array $d = []): void
    {
        $db = $this->app->db();
        $path = self::cut((string) ($d['path'] ?? ($this->request ? $this->request->path : '')));
        $now = $db->now();
        $db->insert('visitor_events', ['session_id' => $sid, 'type' => $type, 'path' => $path, 'product_id' => (int) ($d['product_id'] ?? 0),
            'qty' => (int) ($d['qty'] ?? 0), 'value' => round((float) ($d['value'] ?? 0), 2), 'meta' => mb_substr((string) ($d['meta'] ?? ''), 0, 120), 'created_at' => $now]);
        $set = ['last_seen_at = ?'];
        $params = [$now];
        if (isset(self::COUNTERS[$type])) {
            $set[] = self::COUNTERS[$type] . ' = ' . self::COUNTERS[$type] . ' + 1';
        }
        if ($type === 'page_view') {
            $set[] = 'exit_path = ?';
            $params[] = $path;
        }
        if ($type === 'begin_checkout') {
            $set[] = 'checkout = 1';
        }
        if ($type === 'order') {
            $set[] = 'checkout = 1';
            $set[] = 'order_id = ?';
            $params[] = (int) ($d['order_id'] ?? 0);
            $set[] = 'revenue = ?';
            $params[] = round((float) ($d['value'] ?? 0), 2);
        }
        if ($this->request && ($cid = $this->customerId()) > 0) {
            $set[] = 'customer_id = ?';
            $params[] = $cid;
        }
        $params[] = $sid;
        $db->query('UPDATE visitor_sessions SET ' . implode(', ', $set) . ' WHERE id = ?', $params);
    }

    /** Sayfadan ayrılırken gelen işaret: kalma süresini ve çıkış sayfasını günceller (yeni ziyaret açmaz). */
    public function leave(string $path): void
    {
        if (!$this->active()) {
            return;
        }
        $db = $this->app->db();
        $last = $db->first('SELECT id, last_seen_at FROM visitor_sessions WHERE visitor_id = ? ORDER BY id DESC LIMIT 1', [$this->visitor]);
        if ($last && strtotime((string) $last['last_seen_at']) >= time() - self::SESSION_MINUTES * 60) {
            $db->query('UPDATE visitor_sessions SET last_seen_at = ?, exit_path = ? WHERE id = ?', [$db->now(), self::cut($path), (int) $last['id']]);
        }
    }

    /** Sipariş ödendiğinde (ödeme dönüşü çerezsiz gelebilir) siparişin ziyaretine "purchase" olayı ekler. */
    public function orderPaid(int $orderId, string $number, float $total): void
    {
        $db = $this->app->db();
        $sid = (int) $db->value('SELECT id FROM visitor_sessions WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]);
        if ($sid > 0 && !$db->value("SELECT id FROM visitor_events WHERE session_id = ? AND type = 'purchase' AND meta = ?", [$sid, $number])) {
            $db->insert('visitor_events', ['session_id' => $sid, 'type' => 'purchase', 'path' => '', 'product_id' => 0, 'qty' => 0, 'value' => round($total, 2),
                'meta' => mb_substr($number, 0, 120), 'created_at' => $db->now()]);
        }
    }

    /** Saklama süresi dolan kayıtları siler (varsayılan 13 ay). */
    public function prune(): int
    {
        $days = setting_int('analytics.retention_days', 395, 30);
        $cut = date('Y-m-d H:i:s', time() - $days * 86400);
        $db = $this->app->db();
        $n = (int) $db->query('DELETE FROM visitor_events WHERE created_at < ?', [$cut])->rowCount();
        $n += (int) $db->query('DELETE FROM visitor_sessions WHERE last_seen_at < ?', [$cut])->rowCount();
        return $n;
    }

    private function customerId(): int
    {
        try {
            return $this->app->container->has('customers') ? (int) $this->app->container->get('customers')->id() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function cut(string $path): string
    {
        $path = '/' . ltrim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $path), '/');
        return mb_substr($path, 0, 190);
    }
}
