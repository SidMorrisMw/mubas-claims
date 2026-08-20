<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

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
     * Short display label for space-constrained UI (session badges): "Sem 2"
     * once an admin has mapped this semester's number, otherwise the cleaned
     * academic-year name. The 2025/2026 -> Semester 2 mapping isn't
     * derivable from the API — see App\Http\Controllers\Admin\SemestersController.
     */
    public function shortLabel(): string
    {
        return $this->semester_number !== null
            ? "Sem {$this->semester_number}"
            : $this->cleanName();
    }

    /**
     * Fuller display label for hover/tooltip detail: "Semester 2 (2025/2026)"
     * once numbered, otherwise the cleaned academic-year name.
     */
    public function fullLabel(): string
    {
        if ($this->semester_number === null) {
            return $this->cleanName();
        }

        $year = $this->academicYear();

        return $year !== '' ? "Semester {$this->semester_number} ({$year})" : "Semester {$this->semester_number}";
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
