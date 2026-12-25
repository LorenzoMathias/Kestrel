<?php

namespace App\Rules;

use App\Services\UrlValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeUrl implements ValidationRule
{
    public function __construct(
        private readonly ?UrlValidator $validator = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute field must be a valid URL.');

            return;
        }

        $validator = $this->validator ?? app(UrlValidator::class);
        $error = $validator->validate($value);

        if ($error !== null) {
            $fail($error);
        }
    }
}
