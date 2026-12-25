<?php

namespace App\Services;

use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

class DiffService
{
    private readonly Differ $differ;

    public function __construct(?Differ $differ = null)
    {
        $this->differ = $differ ?? new Differ(new UnifiedDiffOutputBuilder);
    }

    /**
     * Compute a line-by-line structured diff payload between previous and new text.
     *
     * @return array{
     *     summary: array{added: int, removed: int},
     *     lines: list<array{type: 'unchanged'|'added'|'removed', content: string}>
     * }
     */
    public function diff(string $oldText, string $newText): array
    {
        $oldLines = $this->splitLines($oldText);
        $newLines = $this->splitLines($newText);

        $rawDiff = $this->differ->diffToArray($oldLines, $newLines);

        $added = 0;
        $removed = 0;
        $lines = [];

        foreach ($rawDiff as [$content, $type]) {
            $lineType = match ($type) {
                Differ::ADDED => 'added',
                Differ::REMOVED => 'removed',
                default => 'unchanged',
            };

            if ($lineType === 'added') {
                $added++;
            } elseif ($lineType === 'removed') {
                $removed++;
            }

            $lines[] = [
                'type' => $lineType,
                'content' => (string) $content,
            ];
        }

        return [
            'summary' => [
                'added' => $added,
                'removed' => $removed,
            ],
            'lines' => $lines,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $text): array
    {
        if ($text === '') {
            return [];
        }

        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }
}
