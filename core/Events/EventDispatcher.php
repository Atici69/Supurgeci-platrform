<?php
declare(strict_types=1);

namespace Sp\Core\Events;

/**
 * Olay tabanlı genişletme noktası.
 *
 *  - dispatch('order.created', $payload): dinleyicileri sırayla çağırır.
 *  - filter('product.price', $value, $ctx): değeri dinleyicilerden geçirir.
 *
 * Modüller birbirini doğrudan çağırmak yerine olaylarla haberleşir; böylece
 * bir modül kapatıldığında diğerleri bozulmaz.
 */
final class EventDispatcher
{
    /** @var array<string, array<int, list<callable>>> */
    private array $listeners = [];
    /** @var list<callable(string, array): void> olayların tamamını izleyenler (webhook, kayıt) */
    private array $wildcards = [];

    public function on(string $event, callable $listener, int $priority = 10): void
    {
        $this->listeners[$event][$priority][] = $listener;
    }

    /** @param callable(string, array<string, mixed>): void $listener */
    public function onAny(callable $listener): void
    {
        $this->wildcards[] = $listener;
    }

    /** @param array<string, mixed> $payload */
    public function dispatch(string $event, array $payload = []): void
    {
        foreach ($this->sorted($event) as $l) {
            $l($payload, $event);
        }
        foreach ($this->wildcards as $w) {
            $w($event, $payload);
        }
    }

    /** @param array<string, mixed> $context */
    public function filter(string $event, mixed $value, array $context = []): mixed
    {
        foreach ($this->sorted($event) as $l) {
            $value = $l($value, $context);
        }
        return $value;
    }

    public function hasListeners(string $event): bool
    {
        return !empty($this->listeners[$event]);
    }

    /** @return list<callable> */
    private function sorted(string $event): array
    {
        if (empty($this->listeners[$event])) {
            return [];
        }
        $by = $this->listeners[$event];
        ksort($by);
        return array_merge(...array_values($by));
    }
}
