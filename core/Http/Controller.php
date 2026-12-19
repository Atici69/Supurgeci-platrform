<?php
declare(strict_types=1);

namespace Sp\Core\Http;

use Sp\Core\App;

/** Denetleyicilerin ortak yardımcıları. */
abstract class Controller
{
    public function __construct(protected App $app)
    {
    }

    /** @param array<string, mixed> $data */
    protected function view(string $name, array $data = [], int $status = 200): Response
    {
        $this->app->view()->resetSections();
        return Response::html($this->app->view()->render($name, $data), $status);
    }

    protected function back(Request $r, string $fallback = '/'): Response
    {
        $ref = (string) ($r->server['HTTP_REFERER'] ?? '');
        $base = url('/');
        return Response::redirect($ref !== '' && str_starts_with($ref, rtrim($base, '/')) ? $ref : url($fallback));
    }

    protected function redirect(string $path, string $flash = '', string $type = 'success'): Response
    {
        if ($flash !== '') {
            $this->app->session()->flash($flash, $type);
        }
        return Response::redirect(url($path));
    }

    /**
     * Basit doğrulama. Kurallar: required, email, int, numeric, min:n, max:n, in:a|b
     * @param array<string, string> $rules
     * @return array<string, string> hata mesajları (alan => mesaj)
     */
    protected function validate(Request $r, array $rules, array $labels = []): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleStr) {
            $v = $r->input($field);
            $label = $labels[$field] ?? $field;
            foreach (explode('|', $ruleStr) as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, '');
                $empty = $v === null || $v === '' || $v === [];
                $msg = match (true) {
                    $name === 'required' && $empty => "$label zorunlu.",
                    $empty => null,
                    $name === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL) => "$label geçerli bir e-posta olmalı.",
                    $name === 'int' && filter_var($v, FILTER_VALIDATE_INT) === false => "$label tam sayı olmalı.",
                    $name === 'numeric' && !is_numeric(self::normalizeNumber((string) $v)) => "$label sayı olmalı.",
                    $name === 'min' && is_string($v) && mb_strlen($v) < (int) $arg => "$label en az $arg karakter olmalı.",
                    $name === 'max' && is_string($v) && mb_strlen($v) > (int) $arg => "$label en fazla $arg karakter olabilir.",
                    $name === 'in' && !in_array((string) $v, explode(',', $arg), true) => "$label geçersiz.",
                    default => null,
                };
                if ($msg) {
                    $errors[$field] = $msg;
                    break;
                }
            }
        }
        return $errors;
    }

    /** "1.234,50" veya "1234.50" → 1234.5 */
    protected static function decimal(mixed $v): float
    {
        $s = self::normalizeNumber((string) $v);
        return is_numeric($s) ? round((float) $s, 2) : 0.0;
    }

    /** Türkçe sayı biçimini ("12.499,90") PHP biçimine ("12499.90") çevirir. */
    protected static function normalizeNumber(string $s): string
    {
        $s = str_replace([' ', '₺', 'TL'], '', trim($s));
        return str_contains($s, ',') ? str_replace(['.', ','], ['', '.'], $s) : $s;
    }
}
