<?php
declare(strict_types=1);

namespace Sp\Core\Queue;

final class JobResult
{
    /** @param array<string, mixed> $state */
    private function __construct(
        public readonly bool $finished,
        public readonly array $state,
        public readonly int $progress,
        public readonly string $message,
    ) {
    }

    /** @param array<string, mixed> $state */
    public static function done(string $message = '', array $state = []): self
    {
        return new self(true, $state, 100, $message);
    }

    /** @param array<string, mixed> $state */
    public static function continue(array $state, int $progress = 0, string $message = ''): self
    {
        return new self(false, $state, max(0, min(99, $progress)), $message);
    }
}
