<?php

namespace App\Exceptions;

use RuntimeException;

class SelectorNotFoundException extends RuntimeException
{
    public function __construct(public readonly string $selector, ?string $message = null)
    {
        parent::__construct($message ?? "CSS selector '{$selector}' matched no elements.");
    }
}
