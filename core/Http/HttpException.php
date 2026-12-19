<?php
declare(strict_types=1);

namespace Sp\Core\Http;

final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message, $status);
    }
}
