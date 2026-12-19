<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice\Providers;

use Sp\Core\App;
use Sp\Modules\Invoice\Provider;

/**
 * Entegratör bağlantı iskeleti: panel alanları entegratörün istediği bilgilere göre tanımlı.
 * İstek kodu, seçilen entegratörün teknik belgesi ve test hesabıyla alt sınıfta yazılır; o zamana kadar açık bir hatayla durur.
 */
class IntegratorApi implements Provider
{
    public const LIST = [
        'parasut' => ['Paraşüt', [['key' => 'company_id', 'label' => 'Firma numarası', 'type' => 'text'], ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'Client Secret', 'type' => 'secret'], ['key' => 'username', 'label' => 'Kullanıcı e-postası', 'type' => 'text'],
            ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret']]],
        'bifatura' => ['BiFatura', [['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret'],
            ['key' => 'token', 'label' => 'API anahtarı', 'type' => 'secret']]],
        'edm' => ['EDM Bilişim', [['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret']]],
        'uyumsoft' => ['Uyumsoft', [['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret']]],
        'nilvera' => ['Nilvera', [['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'secret']]],
    ];

    public function __construct(private string $code)
    {
    }

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return self::LIST[$this->code][0] ?? $this->code;
    }

    public function fields(): array
    {
        return array_merge(self::LIST[$this->code][1] ?? [], [
            ['key' => 'series', 'label' => 'Fatura seri ön eki', 'type' => 'text', 'help' => 'Ör. SPG (GİB numarasının ilk 3 harfi)'],
            ['key' => 'test_mode', 'label' => 'Test ortamı', 'type' => 'bool'],
        ]);
    }

    public function ready(): bool
    {
        return false;
    }

    public function issue(App $app, array $data, array $config): array
    {
        return ['ok' => false, 'message' => $this->label() . ' bağlantısı, entegratörün teknik belgesi ve test hesabıyla tamamlanacak. Şimdilik faturayı entegratör panelinden kesip PDF\'ini siparişe yükleyin.'];
    }

    public function test(App $app, array $config): array
    {
        return ['ok' => false, 'message' => 'Bağlantı henüz tamamlanmadı (teknik belge bekleniyor).'];
    }
}
