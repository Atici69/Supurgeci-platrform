<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/** Mağaza e-postaları: shop::mail/{şablon} görünümleri ortak düzenle (mail/layout) gönderilir. Tema geçersiz kılabilir. */
final class ShopMail
{
    public function __construct(private App $app)
    {
    }

    /** @param array<string, mixed> $data */
    public function send(string $to, string $subject, string $template, array $data = []): bool
    {
        try {
            $view = $this->app->view();
            $body = $view->render('shop::mail/' . $template, $data + ['subject' => $subject]);
            $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
        } catch (\Throwable $e) {
            $this->app->logger()->log('error', 'E-posta şablonu işlenemedi: ' . $e->getMessage(), ['template' => $template], 'mail');
            return false;
        }
        return $this->app->mailer()->send($to, $subject . ' | ' . setting('site.name', 'Süpürgeci'), $html, setting('site.email'));
    }
}
