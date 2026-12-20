<?php
declare(strict_types=1);

namespace Sp\Core\Mail;

use Sp\Core\Log\Logger;
use Sp\Core\Support\Settings;

/**
 * E-posta gönderici. Sürücüler: smtp (önerilen), mail (PHP mail()), log (yalnızca kayda yazar; geliştirme ve testler).
 * Ayarlar: mail.driver, mail.host, mail.port, mail.encryption (tls|ssl|none), mail.username, mail.password (gizli),
 * mail.from_email, mail.from_name.
 */
final class Mailer
{
    /** @var list<array{to: string, subject: string, html: string}> log sürücüsünde gönderilenler (testler okur) */
    public array $sent = [];

    public function __construct(private Settings $settings, private Logger $logger)
    {
    }

    public function send(string $to, string $subject, string $html, string $replyTo = ''): bool
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $driver = $this->settings->get('mail.driver', 'log');
        try {
            $ok = match ($driver) {
                'smtp' => $this->smtp($to, $subject, $html, $replyTo),
                'mail' => $this->phpMail($to, $subject, $html, $replyTo),
                default => $this->toLog($to, $subject, $html),
            };
        } catch (\Throwable $e) {
            $ok = false;
            $this->logger->log('error', 'E-posta gönderilemedi: ' . $e->getMessage(), ['to' => $to, 'subject' => $subject], 'mail');
        }
        if ($ok && $driver !== 'log') {
            $this->logger->log('info', 'E-posta gönderildi', ['to' => $to, 'subject' => $subject], 'mail');
        }
        return $ok;
    }

    private function from(): array
    {
        $email = $this->settings->get('mail.from_email') ?: 'no-reply@' . (parse_url((string) url('/'), PHP_URL_HOST) ?: 'localhost');
        return [$email, $this->settings->get('mail.from_name') ?: $this->settings->get('site.name', 'Süpürgeci')];
    }

    private function toLog(string $to, string $subject, string $html): bool
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
        $this->logger->log('info', 'E-posta (log sürücüsü, gönderilmedi)', ['to' => $to, 'subject' => $subject], 'mail');
        return true;
    }

    /** @return string RFC 5322 başlık + gövde */
    private function message(string $to, string $subject, string $html, string $replyTo): string
    {
        [$fromEmail, $fromName] = $this->from();
        $boundary = 'sp' . bin2hex(random_bytes(8));
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/tr|\/h\d|\/li)[^>]*>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $h = [
            'Date: ' . date('r'),
            'From: ' . $this->encode($fromName) . " <$fromEmail>",
            "To: <$to>",
            'Subject: ' . $this->encode($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($fromEmail, '@'), 1) . '>',
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $h[] = "Reply-To: <$replyTo>";
        }
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
            . "--$boundary--\r\n";
        return implode("\r\n", $h) . "\r\n\r\n" . $body;
    }

    private function encode(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private function phpMail(string $to, string $subject, string $html, string $replyTo): bool
    {
        $msg = $this->message($to, $subject, $html, $replyTo);
        [$headers, $body] = explode("\r\n\r\n", $msg, 2);
        $headers = implode("\r\n", array_filter(explode("\r\n", $headers), fn($l) => !str_starts_with($l, 'To:') && !str_starts_with($l, 'Subject:')));
        [$fromEmail] = $this->from();
        if (!function_exists('mail')) {
            return false;   // sunucuda mail() kapalı: Ayarlar'dan SMTP seçilmeli
        }
        return mail($to, $this->encode($subject), $body, $headers, '-f' . $fromEmail);
    }

    private function smtp(string $to, string $subject, string $html, string $replyTo): bool
    {
        $host = $this->settings->get('mail.host');
        $port = (int) ($this->settings->get('mail.port') ?: 587);
        $enc = $this->settings->get('mail.encryption', 'tls');
        if ($host === '') {
            throw new \RuntimeException('SMTP sunucusu ayarlanmamış.');
        }
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
        if (!$fp) {
            throw new \RuntimeException("SMTP bağlantısı kurulamadı: $errstr");
        }
        stream_set_timeout($fp, 20);
        $read = function () use ($fp): string {
            $out = '';
            while (($line = fgets($fp, 1024)) !== false) {
                $out .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            return $out;
        };
        $cmd = function (string $c, array $ok) use ($fp, $read): string {
            if ($c !== '') {
                fwrite($fp, $c . "\r\n");
            }
            $res = $read();
            if (!in_array((int) substr($res, 0, 3), $ok, true)) {
                throw new \RuntimeException('SMTP hatası: ' . trim($res));
            }
            return $res;
        };
        $ehlo = parse_url((string) url('/'), PHP_URL_HOST) ?: 'localhost';
        $cmd('', [220]);
        $cmd("EHLO $ehlo", [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('SMTP TLS başlatılamadı.');
            }
            $cmd("EHLO $ehlo", [250]);
        }
        $user = $this->settings->get('mail.username');
        if ($user !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($user), [334]);
            $cmd(base64_encode($this->settings->secret('mail.password')), [235]);
        }
        [$fromEmail] = $this->from();
        $cmd("MAIL FROM:<$fromEmail>", [250]);
        $cmd("RCPT TO:<$to>", [250, 251]);
        $cmd('DATA', [354]);
        $data = preg_replace('/^\./m', '..', $this->message($to, $subject, $html, $replyTo));
        $cmd($data . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
        return true;
    }
}
