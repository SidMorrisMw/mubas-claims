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
     * Just the academic-year portion, e.g. "Semester , 2025/2026" -> "2025/2026" —
     * paired with the admin-set semester_number in fullLabel().
     */
    protected function academicYear(): string
    {
        $withoutLabel = preg_replace('/^\s*semester\s*/i', '', (string) $this->name);

        return trim(preg_replace('/\s+/', ' ', str_replace(',', '', $withoutLabel)));
    }

    /**
     * THE semester label, used by every page: "Semester 1 (2026/2027)",
     * built from this row's admin-set number and its academic year, never
     * from a raw id and never from a date. An unnumbered row falls back to
     * its cleaned academic-year name rather than inventing a number.
     */
    public function fullLabel(): string
    {
        if ($this->semester_number === null) {
            return $this->cleanName();
        }

        $year = $this->academicYear();

        return $year !== '' ? "Semester {$this->semester_number} ({$year})" : "Semester {$this->semester_number}";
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
        if ($this->semester_number === null) {
            return $this->cleanName();
        }

        $year = $this->academicYear();

        return $year !== '' ? "Semester {$this->semester_number}, {$year}" : "Semester {$this->semester_number}";
    }
}
