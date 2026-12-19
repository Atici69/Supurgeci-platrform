<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;

final class AiTest extends TestCase
{
    public function testProductCopyCampaignAndErrors(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'ai']);
        $db = $app->db();
        $sent = [];
        $reply = ['status' => 200, 'body' => ''];
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $b) use (&$sent, &$reply) {
            $sent[] = ['url' => $u, 'headers' => $h, 'body' => json_decode($b, true)];
            return $reply;
        }));
        $this->loginAsAdmin();
        $pid = $app->container->get('catalog')->save(['name' => 'Süpürgeci Roborock S7 Yan Fırça', 'sku' => 'SPG-1', 'price' => 200, 'stock' => 5,
            'specs' => [['k' => 'Malzeme', 'v' => 'Naylon']]]);

        // anahtar yokken istek gitmez
        $this->request('POST', '/yonetim/yapay-zeka/urun/' . $pid, ['ai_note' => '']);
        $this->assertSame(0, count($sent));
        $this->assertContains('Taslak oluştur', $this->request('GET', '/yonetim/urunler/' . $pid)->body . 'Taslak oluştur');

        $this->request('POST', '/yonetim/yapay-zeka/ayarlar', ['api_key' => 'sk-ant-test', 'model' => 'claude-opus-5-5', 'effort' => 'medium', 'fallback' => '1',
            'store_facts' => "Uymazsa ücretsiz değişim"]);
        $this->assertSame('sk-ant-test', $app->settings()->secret('ai.api_key'));

        // ürün taslağı: yapılandırılmış çıktı, kayda yazılmaz
        $reply = ['status' => 200, 'body' => json_encode(['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
            'content' => [['type' => 'text', 'text' => json_encode(['description_html' => '<p>Naylon yan fırça.</p><script>x</script>', 'short_description' => 'S7 için yan fırça',
                'seo_title' => 'Roborock S7 Yan Fırça', 'seo_description' => 'Naylon yan fırça.'])]]])];
        $page = $this->request('POST', '/yonetim/yapay-zeka/urun/' . $pid, ['ai_note' => 'kısa tut']);
        $this->assertSame(200, $page->status);
        $this->assertContains('Roborock S7 Yan Fırça', $page->body);
        $this->assertNotContains('<script>x', $page->body);
        $req = end($sent);
        $this->assertSame('https://api.anthropic.com/v1/messages', $req['url']);
        $this->assertSame('sk-ant-test', $req['headers']['x-api-key']);
        $this->assertSame('2026-10-21', $req['headers']['anthropic-version']);
        $this->assertSame('server-side-fallback-2026-07-01', $req['headers']['anthropic-beta']);
        $this->assertSame('claude-opus-5-5', $req['body']['model']);
        $this->assertSame('adaptive', $req['body']['thinking']['type']);
        $this->assertSame('json_schema', $req['body']['output_config']['format']['type']);
        $this->assertContains('Naylon', $req['body']['messages'][0]['content']);
        $this->assertContains('Uymazsa ücretsiz değişim', $req['body']['system']);
        $this->assertSame('', (string) $app->container->get('catalog')->find($pid)['seo_title'], 'onaysız kaydedilmez');
        $log = $db->first('SELECT * FROM ai_logs ORDER BY id DESC');
        $this->assertSame(0.014, (float) $log['cost_usd'], '1000×4 + 500×20 / 1M');

        // yalnızca işaretlenen alanlar kaydedilir
        $this->request('POST', '/yonetim/yapay-zeka/urun/' . $pid . '/kaydet', ['use_seo_title' => '1', 'seo_title' => 'Roborock S7 Yan Fırça', 'description' => '<p>yazılmamalı</p>']);
        $p = $app->container->get('catalog')->find($pid);
        $this->assertSame('Roborock S7 Yan Fırça', $p['seo_title']);
        $this->assertNotContains('yazılmamalı', (string) $p['description']);

        // kampanya metni ve red
        $reply = ['status' => 200, 'body' => json_encode(['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Süpürgeci: Yan fırçalarda %15 indirim!']]])];
        $this->request('POST', '/yonetim/yapay-zeka/metin', ['type' => 'sms', 'topic' => 'Yan fırça indirimi']);
        $this->assertContains('%15 indirim', $this->request('GET', '/yonetim/yapay-zeka')->body);
        $reply = ['status' => 200, 'body' => json_encode(['stop_reason' => 'refusal', 'usage' => ['input_tokens' => 5, 'output_tokens' => 0], 'content' => []])];
        $this->request('POST', '/yonetim/yapay-zeka/metin', ['type' => 'sms', 'topic' => 'Başka bir konu']);
        $this->assertSame('refusal', $db->value('SELECT status FROM ai_logs ORDER BY id DESC LIMIT 1'));
        $reply = ['status' => 401, 'body' => json_encode(['error' => ['message' => 'invalid x-api-key']])];
        $this->assertContains('Anahtar geçersiz', $app->container->get('ai.writer')->test()['message']);
    }
}
