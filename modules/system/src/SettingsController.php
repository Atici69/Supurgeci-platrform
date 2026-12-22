<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;

/**
 * Mağaza ayarları. Modüller kendi ayar bölümlerini ekler:
 *   events()->filter('admin.settings.sections', $sections)
 * Her alan: key, label, type (text|textarea|number|bool|select|secret|color), options, help.
 * "secret" türü şifrelenerek saklanır ve formda gösterilmez.
 */
final class SettingsController extends AdminController
{
    public function index(Request $r): Response
    {
        return $this->page('system::settings', 'Ayarlar', ['sections' => $this->sections(), 'settings' => $this->app->settings()]);
    }

    public function save(Request $r): Response
    {
        $s = $this->app->settings();
        $changed = [];
        foreach ($this->sections() as $section) {
            foreach ($section['fields'] as $f) {
                $name = str_replace('.', '__', $f['key']);
                $type = $f['type'] ?? 'text';
                if ($type === 'bool') {
                    $v = $r->input($name) ? '1' : '0';
                } elseif ($type === 'secret') {
                    $v = (string) ($r->post[$name] ?? '');
                    if ($v === '') {
                        continue;   // boş bırakılırsa mevcut değer korunur
                    }
                    $s->setSecret($f['key'], $v);
                    $changed[] = $f['key'];
                    continue;
                } else {
                    $v = $r->str($name);
                    if ($type === 'select' && !array_key_exists($v, $f['options'] ?? [])) {
                        continue;
                    }
                    if ($type === 'number') {
                        // "3.000" / "79,90 TL" gibi Türkçe yazımı düz sayıya çevir; boşsa boş kalır
                        $n = parse_number($v);
                        $v = $n === null ? (trim($v) === '' ? '' : '0') : rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
                    }
                }
                if ($s->get($f['key']) !== $v) {
                    $s->set($f['key'], $v);
                    $changed[] = $f['key'];
                }
            }
        }
        $this->app->cache()->flush();
        Activity::log('settings.update', 'settings', 0, ['keys' => $changed]);
        return $this->redirect('/yonetim/ayarlar', 'Ayarlar kaydedildi.');
    }

    /** @return list<array{title: string, fields: list<array<string, mixed>>}> */
    private function sections(): array
    {
        $base = [
            ['title' => 'Mağaza', 'fields' => [
                ['key' => 'site.name', 'label' => 'Mağaza adı', 'type' => 'text'],
                ['key' => 'site.tagline', 'label' => 'Kısa slogan', 'type' => 'text', 'help' => 'Başlık çubuğunda ve arama sonuçlarında görünür.'],
                ['key' => 'site.email', 'label' => 'İletişim e-postası', 'type' => 'text'],
                ['key' => 'site.phone', 'label' => 'Telefon', 'type' => 'text'],
                ['key' => 'site.whatsapp', 'label' => 'WhatsApp numarası', 'type' => 'text', 'help' => 'Ülke koduyla, ör. 905xxxxxxxxx'],
                ['key' => 'site.address', 'label' => 'Adres', 'type' => 'textarea'],
                ['key' => 'site.company', 'label' => 'Ticari unvan', 'type' => 'text'],
                ['key' => 'site.tax', 'label' => 'Vergi dairesi / no', 'type' => 'text'],
                ['key' => 'site.mersis', 'label' => 'MERSİS no', 'type' => 'text'],
            ]],
            ['title' => 'Görünüm', 'fields' => [
                ['key' => 'theme', 'label' => 'Tema', 'type' => 'select', 'options' => $this->themes()],
                ['key' => 'theme.primary', 'label' => 'Kurumsal renk', 'type' => 'color', 'help' => 'Varsayılan: #0B5FFF'],
                ['key' => 'site.maintenance', 'label' => 'Bakım modu (ziyaretçiler bakım sayfası görür)', 'type' => 'bool'],
            ]],
            ['title' => 'SEO', 'fields' => [
                ['key' => 'seo.title', 'label' => 'Ana sayfa başlığı', 'type' => 'text'],
                ['key' => 'seo.description', 'label' => 'Ana sayfa açıklaması', 'type' => 'textarea'],
                ['key' => 'seo.google_verification', 'label' => 'Google Search Console doğrulama kodu', 'type' => 'text'],
                ['key' => 'seo.ga4', 'label' => 'Google Analytics 4 ölçüm kimliği', 'type' => 'text', 'help' => 'G-XXXXXXX'],
            ]],
            ['title' => 'E-posta gönderimi', 'fields' => [
                ['key' => 'mail.driver', 'label' => 'Gönderim yöntemi', 'type' => 'select', 'options' => ['log' => 'Gönderme, yalnızca kayda yaz (kurulum/test)', 'smtp' => 'SMTP (önerilen)', 'mail' => 'Sunucunun mail() işlevi']],
                ['key' => 'mail.host', 'label' => 'SMTP sunucusu', 'type' => 'text', 'help' => 'Natro için genellikle mail.alanadiniz.com'],
                ['key' => 'mail.port', 'label' => 'SMTP portu', 'type' => 'number', 'help' => '587 (TLS) veya 465 (SSL)'],
                ['key' => 'mail.encryption', 'label' => 'Şifreleme', 'type' => 'select', 'options' => ['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => 'Yok']],
                ['key' => 'mail.username', 'label' => 'SMTP kullanıcı adı', 'type' => 'text'],
                ['key' => 'mail.password', 'label' => 'SMTP şifresi', 'type' => 'secret'],
                ['key' => 'mail.from_email', 'label' => 'Gönderen adresi', 'type' => 'text', 'help' => 'ör. siparis@supurgeci.com.tr'],
                ['key' => 'mail.from_name', 'label' => 'Gönderen adı', 'type' => 'text'],
                ['key' => 'mail.admin_to', 'label' => 'Yeni sipariş bildirimlerinin gideceği adres', 'type' => 'text'],
            ]],
        ];
        return (array) $this->app->events()->filter('admin.settings.sections', $base);
    }

    /** @return array<string, string> */
    private function themes(): array
    {
        $out = [];
        foreach (glob($this->app->path('themes/*/theme.json')) ?: [] as $f) {
            $d = (array) json_decode((string) file_get_contents($f), true);
            $out[basename(dirname($f))] = (string) ($d['name'] ?? basename(dirname($f)));
        }
        return $out ?: ['supurgeci' => 'Süpürgeci'];
    }
}
