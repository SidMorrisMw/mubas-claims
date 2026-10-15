<?php

namespace Tests\Feature;

use App\Models\Semester;
use Tests\TestCase;

class SemesterLabelTest extends TestCase
{
    public function test_labels_fall_back_to_the_cleaned_academic_year_name_when_unnumbered(): void
    {
        $semester = new Semester(['name' => 'Semester , 2025/2026']);

        $this->assertNull($semester->semester_number);
        $this->assertSame('Semester 2025/2026', $semester->cleanName());
        $this->assertSame('Semester 2025/2026', $semester->shortLabel());
        $this->assertSame('Semester 2025/2026', $semester->fullLabel());
    }

    public function test_labels_use_the_admin_set_semester_number_once_present(): void
    {
        $semester = new Semester(['name' => 'Semester , 2025/2026', 'semester_number' => 2]);

        // One label everywhere: the short form is the same text.
        $this->assertSame('Semester 2 (2025/2026)', $semester->shortLabel());
        $this->assertSame('Semester 2 (2025/2026)', $semester->fullLabel());
        // cleanName() is unaffected by numbering — it's the raw-identity form.
        $this->assertSame('Semester 2025/2026', $semester->cleanName());
    }
}
