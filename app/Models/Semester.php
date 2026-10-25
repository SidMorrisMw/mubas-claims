<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

#[Fillable(['external_id', 'name', 'start_date', 'end_date', 'academic_year_id', 'status', 'semester_number', 'synced_at'])]
class Semester extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'semester_number' => 'integer',
        ];
    }

    /**
     * The API's semester names sometimes arrive malformed — a stray comma
     * where a semester number should be, e.g. "Semester , 2025/2026". Strip
     * stray commas and collapse the resulting whitespace for display.
     */
    public function cleanName(): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace(',', '', (string) $this->name)));
    }

    /**
     * The academic year only, e.g. "2026/2027", taken with a strict pattern
     * from wherever it sits in the name ("Semester 1, 2026/2027" and
     * "Semester , 2026/2027" both give "2026/2027"). Empty when the name
     * carries none. Never a stripped remainder, so a number in the name
     * can not leak into the label.
     */
    protected function academicYear(): string
    {
        return preg_match('~\b(\d{4})\s*/\s*(\d{4})\b~', (string) $this->name, $m) ? $m[1].'/'.$m[2] : '';
    }

    /**
     * The semester number: the admin-set one, otherwise the one the name
     * itself carries ("Semester 2, 2025/2026"), otherwise none.
     */
    public function number(): ?int
    {
        if ($this->semester_number !== null) {
            return (int) $this->semester_number;
        }

        return preg_match('~\bsemester\s*(\d+)\b~i', (string) $this->name, $m) ? (int) $m[1] : null;
    }

    /**
     * THE semester label, used by every page: "Semester 1 (2026/2027)",
     * built from this row's admin-set number and its academic year, never
     * from a raw id and never from a date. An unnumbered row falls back to
     * its cleaned academic-year name rather than inventing a number.
     */
    public function fullLabel(): string
    {
        $number = $this->number();

        if ($number === null) {
            return $this->cleanName();
        }

        $year = $this->academicYear();

        return $year !== '' ? "Semester {$number} ({$year})" : "Semester {$number}";
    }

    /**
     * The semester's dates as Blantyre calendar dates, "2 Aug 2026 to 30 Oct 2026".
     * A missing date shows as a dash.
     */
    public function dateRange(): string
    {
        $expander = app(\App\Services\ClaimSessionExpander::class);
        $format = fn (?string $value) => $expander->parseDate($value)?->format('j M Y') ?? '—';

        return $format($this->start_date).' to '.$format($this->end_date);
    }

    /** Kept for old callers: badges now carry the same label as everywhere else. */
    public function shortLabel(): string
    {
        return $this->fullLabel();
    }

    /**
     * Labels for the semesters a set of timetable or claim-session rows
     * reference, keyed by the reference (external id as a string). A
     * reference with no semesters row is simply absent: callers show no
     * label for it rather than a guess. Two records with the same year and
     * number produce the same label.
     *
     * @param  iterable<int, mixed>  $externalIds
     * @return Collection<string, string>
     */
    public static function labelsFor(iterable $externalIds): Collection
    {
        $ids = collect($externalIds)->filter(fn ($id) => $id !== null && $id !== '')->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return static::query()->whereIn('external_id', $ids)->get()
            ->mapWithKeys(fn (Semester $semester) => [(string) $semester->external_id => $semester->fullLabel()]);
    }

    /**
     * Comma-separated form used in the period picker: "Semester 1, 2026/2027"
     * once numbered, otherwise the cleaned academic-year name. Distinct from
     * fullLabel()'s parenthesized form because the picker puts the date
     * range in parens instead (see ClaimSessionExpander::availablePeriods()).
     */
    public function pickerLabel(): string
    {
        $number = $this->number();

        if ($number === null) {
            return $this->cleanName();
        }

        $year = $this->academicYear();

        return $year !== '' ? "Semester {$number}, {$year}" : "Semester {$number}";
    }
}
