<?php

namespace App\Services;

/**
 * @property array<int, array{class_code: string, student_count: int}> $matched
 * @property array<int, string> $unmatched class codes found in the file that the lecturer doesn't teach
 * @property array<int, string> $warnings rows/cells that couldn't be parsed
 */
final readonly class RosterImportResult
{
    public function __construct(
        public array $matched,
        public array $unmatched,
        public array $warnings,
    ) {}
}
