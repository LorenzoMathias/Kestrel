<?php

namespace Tests\Unit;

use App\Services\DiffService;
use PHPUnit\Framework\TestCase;

class DiffServiceTest extends TestCase
{
    private DiffService $diffService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->diffService = new DiffService;
    }

    public function test_detects_added_lines(): void
    {
        $old = "Line 1\nLine 2";
        $new = "Line 1\nLine 2\nLine 3\nLine 4";

        $result = $this->diffService->diff($old, $new);

        $this->assertSame(['added' => 2, 'removed' => 0], $result['summary']);
        $this->assertSame([
            ['type' => 'unchanged', 'content' => 'Line 1'],
            ['type' => 'unchanged', 'content' => 'Line 2'],
            ['type' => 'added', 'content' => 'Line 3'],
            ['type' => 'added', 'content' => 'Line 4'],
        ], $result['lines']);
    }

    public function test_detects_removed_lines(): void
    {
        $old = "Line 1\nLine 2\nLine 3";
        $new = 'Line 1';

        $result = $this->diffService->diff($old, $new);

        $this->assertSame(['added' => 0, 'removed' => 2], $result['summary']);
        $this->assertSame([
            ['type' => 'unchanged', 'content' => 'Line 1'],
            ['type' => 'removed', 'content' => 'Line 2'],
            ['type' => 'removed', 'content' => 'Line 3'],
        ], $result['lines']);
    }

    public function test_detects_modified_lines_without_spurious_trailing_newline_diffs(): void
    {
        $old = "Pricing\nStarter: \$10/mo\nPro: \$29/mo";
        $new = "Pricing\nStarter: \$12/mo\nPro: \$29/mo";

        $result = $this->diffService->diff($old, $new);

        $this->assertSame(['added' => 1, 'removed' => 1], $result['summary']);
        $this->assertSame([
            ['type' => 'unchanged', 'content' => 'Pricing'],
            ['type' => 'removed', 'content' => 'Starter: $10/mo'],
            ['type' => 'added', 'content' => 'Starter: $12/mo'],
            ['type' => 'unchanged', 'content' => 'Pro: $29/mo'],
        ], $result['lines']);
    }

    public function test_handles_identical_texts(): void
    {
        $text = "Alpha\nBeta";

        $result = $this->diffService->diff($text, $text);

        $this->assertSame(['added' => 0, 'removed' => 0], $result['summary']);
        $this->assertSame([
            ['type' => 'unchanged', 'content' => 'Alpha'],
            ['type' => 'unchanged', 'content' => 'Beta'],
        ], $result['lines']);
    }
}
