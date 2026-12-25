<?php

namespace App\Exceptions;

use RuntimeException;

class UnsafeUrlException extends RuntimeException
{
    public function __construct(public readonly string $url, string $reason)
    {
        parent::__construct("Blocked unsafe URL '{$url}': {$reason}");
    }
}
