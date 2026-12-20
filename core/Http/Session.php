<?php
declare(strict_types=1);

namespace Sp\Core\Http;

/**
 * Oturum + CSRF + flash mesajlar. CLI ve testlerde $_SESSION yerine
 * bellek içi dizi kullanılır.
 */
final class Session
{
    /** @var array<string, mixed> */
    private array $memory = [];
    private bool $started = false;

    public function __construct(private bool $native = true)
    {
    }

    public function start(bool $secure): void
    {
        if (!$this->native || $this->started) {
            return;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('sp_sid');
            session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $secure]);
            \Sp\Core\Support\Env::iniSet('session.use_strict_mode', '1');
            session_start();
        }
        $this->started = true;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $s = $this->native && $this->started ? $_SESSION : $this->memory;
        return $s[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        if ($this->native && $this->started) {
            $_SESSION[$key] = $value;
        } else {
            $this->memory[$key] = $value;
        }
    }

    public function forget(string $key): void
    {
        if ($this->native && $this->started) {
            unset($_SESSION[$key]);
        } else {
            unset($this->memory[$key]);
        }
    }

    public function regenerate(): void
    {
        if ($this->native && $this->started) {
            session_regenerate_id(true);
        }
        $this->forget('_csrf');
    }

    public function csrfToken(): string
    {
        $t = $this->get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            $this->set('_csrf', $t);
        }
        return $t;
    }

    public function validCsrf(mixed $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals($this->csrfToken(), $token);
    }

    public function flash(string $message, string $type = 'success'): void
    {
        $f = (array) $this->get('_flash', []);
        $f[] = ['type' => $type, 'message' => $message];
        $this->set('_flash', $f);
    }

    /** @return list<array{type: string, message: string}> */
    public function takeFlash(): array
    {
        $f = (array) $this->get('_flash', []);
        $this->forget('_flash');
        return $f;
    }

    /** @param array<string, mixed> $input */
    public function keepOld(array $input): void
    {
        unset($input['_csrf'], $input['password'], $input['password_confirm']);
        $this->set('_old', $input);
    }

    public function old(string $key, string $default = ''): string
    {
        $o = (array) $this->get('_old', []);
        if (isset($o[$key])) {
            return is_scalar($o[$key]) ? (string) $o[$key] : $default;
        }
        // iç içe alanlar: "ship.full_name"
        foreach (explode('.', $key) as $part) {
            if (!is_array($o) || !array_key_exists($part, $o)) {
                return $default;
            }
            $o = $o[$part];
        }
        return is_scalar($o) ? (string) $o : $default;
    }

    public function clearOld(): void
    {
        $this->forget('_old');
    }
}
