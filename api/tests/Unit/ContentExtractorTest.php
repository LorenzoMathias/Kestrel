<?php

namespace Tests\Unit;

use App\Exceptions\SelectorNotFoundException;
use App\Services\ContentExtractor;
use PHPUnit\Framework\TestCase;

class ContentExtractorTest extends TestCase
{
    private ContentExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extractor = new ContentExtractor;
    }

    public function test_extracts_body_and_strips_script_style_and_noscript_tags(): void
    {
        $html = <<<'HTML'
        <!DOCTYPE html>
        <html>
            <head>
                <title>Ignored Head Title</title>
                <style>.price { color: red; }</style>
                <script>console.log('head script');</script>
            </head>
            <body>
                <style>body { margin: 0; }</style>
                <h1>Pricing Plans</h1>
                <p>Starter:   <strong>$10</strong>/mo</p>
                <script>window.__DATA__ = { nonce: "12345" };</script>
                <noscript>Please enable JavaScript</noscript>
                <p>Pro: $29/mo</p>
            </body>
        </html>
        HTML;

        $result = $this->extractor->extract($html);

        $expected = "Pricing Plans\nStarter: \$10/mo\nPro: \$29/mo";

        $this->assertSame($expected, $result->text);
        $this->assertSame(hash('sha256', $expected), $result->hash);
        $this->assertStringNotContainsString('console.log', $result->text);
        $this->assertStringNotContainsString('color: red', $result->text);
        $this->assertStringNotContainsString('Please enable JavaScript', $result->text);
    }

    public function test_extracts_only_matching_css_selector_nodes(): void
    {
        $html = <<<'HTML'
        <html>
            <body>
                <header>Navigation Banner</header>
                <main>
                    <div class="plan">
                        <h2>Starter</h2>
                        <span class="price">$10</span>
                        <script>track('starter');</script>
                    </div>
                    <div class="plan">
                        <h2>Pro</h2>
                        <span class="price">$29</span>
                    </div>
                </main>
                <footer>Copyright 2026</footer>
            </body>
        </html>
        HTML;

        $result = $this->extractor->extract($html, 'main .plan');

        $expected = "Starter\n\$10\nPro\n\$29";

        $this->assertSame($expected, $result->text);
        $this->assertSame(hash('sha256', $expected), $result->hash);
        $this->assertStringNotContainsString('Navigation Banner', $result->text);
        $this->assertStringNotContainsString('Copyright 2026', $result->text);
    }

    public function test_falls_back_to_full_document_when_body_is_absent(): void
    {
        $fragment = '<article><h2>Update</h2><p>System operational</p></article>';

        $result = $this->extractor->extract($fragment);

        $this->assertSame("Update\nSystem operational", $result->text);
    }

    public function test_normalizes_whitespace_line_endings_and_produces_stable_hash(): void
    {
        $htmlA = "<body><p>Hello    world</p>\r\n\r\n\r\n<p>  Second\t\tline  </p></body>";
        $htmlB = "<body>\n\n  <p>Hello\u{00A0}world</p>\n<p>Second line</p>\n\n</body>";

        $resultA = $this->extractor->extract($htmlA);
        $resultB = $this->extractor->extract($htmlB);

        $this->assertSame("Hello world\nSecond line", $resultA->text);
        $this->assertSame($resultA->text, $resultB->text);
        $this->assertSame($resultA->hash, $resultB->hash);
    }

    public function test_throws_selector_not_found_exception_when_selector_matches_nothing(): void
    {
        $html = '<html><body><div id="content">Hello</div></body></html>';

        $this->expectException(SelectorNotFoundException::class);
        $this->expectExceptionMessage('#does-not-exist');

        $this->extractor->extract($html, '#does-not-exist');
    }

    public function test_throws_selector_not_found_exception_for_invalid_css_selector(): void
    {
        $html = '<html><body><div>Hello</div></body></html>';

        $this->expectException(SelectorNotFoundException::class);

        $this->extractor->extract($html, 'div[unclosed');
    }
}
