<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Defensively parses a CSV class roster exported from the MUBAS school
 * management system. The export format isn't standardised, so this handles
 * two plausible shapes:
 *  - a summary file: one row per class, with a class code column and a
 *    student count column
 *  - a full roster: one row per student, so the class code column repeats
 *    and the count is the number of rows per class code
 * Column headers are matched case-insensitively against known synonyms. If
 * no recognisable header is found, the first column is assumed to be the
 * class code and the second (if present) a count.
 */
class RosterImporter
{
    protected const CLASS_CODE_SYNONYMS = ['class_code', 'class', 'code'];

    protected const COUNT_SYNONYMS = ['students', 'student_count', 'count'];

    /**
     * @param  array<int, string>  $knownClassCodes  class codes the lecturer is actually claiming for
     */
    public function parse(UploadedFile $file, array $knownClassCodes): RosterImportResult
    {
        $rows = $this->readCsv($file);

        if (empty($rows)) {
            return new RosterImportResult(matched: [], unmatched: [], warnings: ['The file appears to be empty.']);
        }

        $header = array_map(fn ($cell) => $this->normalizeHeader((string) $cell), $rows[0]);

        $classCodeIndex = $this->findColumn($header, self::CLASS_CODE_SYNONYMS);
        $countIndex = $this->findColumn($header, self::COUNT_SYNONYMS);
        $hasHeader = $classCodeIndex !== null || $countIndex !== null;

        if ($hasHeader) {
            $dataRows = array_slice($rows, 1);
            $classCodeIndex ??= 0;
        } else {
            // No recognizable header — first column is the class code, second
            // (if present) is a count. Every row, including the first, is data.
            $dataRows = $rows;
            $classCodeIndex = 0;
            $countIndex = count($rows[0]) > 1 ? 1 : null;
        }

        $warnings = [];
        $counts = [];

        if ($countIndex !== null) {
            // Summary shape: explicit count column.
            foreach ($dataRows as $row) {
                $classCode = $this->cellValue($row, $classCodeIndex);

                if ($classCode === null) {
                    continue;
                }

                $rawCount = $row[$countIndex] ?? null;

                if (! is_numeric($rawCount)) {
                    $warnings[] = "Could not read a student count for \"{$classCode}\".";

                    continue;
                }

                $counts[$classCode] = (int) $rawCount;
            }
        } else {
            // Per-student-row shape: count occurrences of each class code.
            foreach ($dataRows as $row) {
                $classCode = $this->cellValue($row, $classCodeIndex);

                if ($classCode === null) {
                    continue;
                }

                $counts[$classCode] = ($counts[$classCode] ?? 0) + 1;
            }
        }

        $knownLookup = collect($knownClassCodes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->unique();

        $matched = [];
        $unmatched = [];

        foreach ($counts as $classCode => $count) {
            if ($knownLookup->contains($classCode)) {
                $matched[] = ['class_code' => $classCode, 'student_count' => $count];
            } else {
                $unmatched[] = $classCode;
            }
        }

        return new RosterImportResult(matched: $matched, unmatched: $unmatched, warnings: $warnings);
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    protected function readCsv(UploadedFile $file): array
    {
        $rows = [];
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return [];
        }

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === 1 && ($row[0] === null || trim((string) $row[0]) === '')) {
                continue;
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    protected function cellValue(array $row, int $index): ?string
    {
        $value = isset($row[$index]) ? trim((string) $row[$index]) : '';

        if ($value === '') {
            return null;
        }

        return strtoupper($value);
    }

    protected function normalizeHeader(string $value): string
    {
        return strtolower(trim(preg_replace('/[\s\-]+/', '_', $value)));
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, string>  $synonyms
     */
    protected function findColumn(array $header, array $synonyms): ?int
    {
        foreach ($header as $index => $cell) {
            if (in_array($cell, $synonyms, true)) {
                return $index;
            }
        }

        return null;
    }
}
