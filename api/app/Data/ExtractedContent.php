<?php

namespace App\Data;

final readonly class ExtractedContent
{
    public function __construct(
        public string $text,
        public string $hash,
    ) {}

    /**
     * @return array{text: string, hash: string}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'hash' => $this->hash,
        ];
    }
}
