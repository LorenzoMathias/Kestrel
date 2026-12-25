<?php

namespace App\Services;

use App\Data\ExtractedContent;
use App\Exceptions\SelectorNotFoundException;
use DOMNode;
use Symfony\Component\CssSelector\Exception\SyntaxErrorException;
use Symfony\Component\DomCrawler\Crawler;

class ContentExtractor
{
    /**
     * Block-level HTML elements that should introduce line breaks during text extraction.
     *
     * @var array<string, true>
     */
    private const BLOCK_TAGS = [
        'address' => true,
        'article' => true,
        'aside' => true,
        'blockquote' => true,
        'caption' => true,
        'dd' => true,
        'details' => true,
        'div' => true,
        'dl' => true,
        'dt' => true,
        'fieldset' => true,
        'figcaption' => true,
        'figure' => true,
        'footer' => true,
        'form' => true,
        'h1' => true,
        'h2' => true,
        'h3' => true,
        'h4' => true,
        'h5' => true,
        'h6' => true,
        'header' => true,
        'li' => true,
        'main' => true,
        'nav' => true,
        'ol' => true,
        'p' => true,
        'pre' => true,
        'section' => true,
        'summary' => true,
        'table' => true,
        'tbody' => true,
        'tfoot' => true,
        'thead' => true,
        'tr' => true,
        'ul' => true,
    ];

    /**
     * Extract normalized text and its SHA-256 hash from raw HTML.
     *
     * @throws SelectorNotFoundException
     */
    public function extract(string $html, ?string $cssSelector = null): ExtractedContent
    {
        $crawler = new Crawler($html);

        // Strip script, style, and noscript elements before text extraction
        $crawler->filter('script, style, noscript')->each(function (Crawler $node): void {
            foreach ($node as $domNode) {
                $domNode->parentNode?->removeChild($domNode);
            }
        });

        $selector = $cssSelector !== null ? trim($cssSelector) : '';

        if ($selector !== '') {
            try {
                $target = $crawler->filter($selector);
            } catch (SyntaxErrorException $e) {
                throw new SelectorNotFoundException(
                    $selector,
                    "Invalid CSS selector '{$selector}': {$e->getMessage()}",
                );
            }

            if ($target->count() === 0) {
                throw new SelectorNotFoundException($selector);
            }
        } else {
            $body = $crawler->filter('body');
            $target = $body->count() > 0 ? $body : $crawler;
        }

        $chunks = [];
        foreach ($target as $domNode) {
            $chunks[] = $this->extractNodeText($domNode);
        }

        $normalizedText = $this->normalize(implode("\n", $chunks));

        return new ExtractedContent(
            text: $normalizedText,
            hash: hash('sha256', $normalizedText),
        );
    }

    /**
     * Normalize extracted text for stable hashing and clean line-by-line diffs.
     */
    public function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\u{00A0}", ' ', $text);

        $lines = explode("\n", $text);
        $normalizedLines = [];

        foreach ($lines as $line) {
            $cleaned = preg_replace('/[ \t]+/u', ' ', trim($line)) ?? '';

            if ($cleaned !== '') {
                $normalizedLines[] = $cleaned;
            }
        }

        return implode("\n", $normalizedLines);
    }

    private function extractNodeText(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return $node->nodeValue ?? '';
        }

        if ($node->nodeType !== XML_ELEMENT_NODE && $node->nodeType !== XML_DOCUMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);

        if ($tag === 'br' || $tag === 'hr') {
            return "\n";
        }

        $buffer = '';
        foreach ($node->childNodes as $child) {
            $buffer .= $this->extractNodeText($child);
        }

        if (isset(self::BLOCK_TAGS[$tag])) {
            return "\n{$buffer}\n";
        }

        if ($tag === 'td' || $tag === 'th') {
            return "{$buffer} ";
        }

        return $buffer;
    }
}
