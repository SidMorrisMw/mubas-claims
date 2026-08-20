<?php

namespace Tests\Feature;

use App\Services\RosterImporter;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class RosterImporterTest extends TestCase
{
    public function test_it_parses_a_summary_shaped_file_with_recognised_headers(): void
    {
        $csv = "class_code,students\nBSE1,45\nBSE2,38\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1', 'BSE2']);

        $this->assertSame([
            ['class_code' => 'BSE1', 'student_count' => 45],
            ['class_code' => 'BSE2', 'student_count' => 38],
        ], $result->matched);
        $this->assertEmpty($result->unmatched);
    }

    public function test_it_parses_a_per_student_row_shaped_file_by_counting_rows_per_class(): void
    {
        $csv = "student_id,class\n1001,BSE1\n1002,BSE1\n1003,BSE1\n1004,BSE2\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1', 'BSE2']);

        $this->assertContains(['class_code' => 'BSE1', 'student_count' => 3], $result->matched);
        $this->assertContains(['class_code' => 'BSE2', 'student_count' => 1], $result->matched);
    }

    public function test_it_ignores_classes_the_lecturer_does_not_teach(): void
    {
        $csv = "class_code,students\nBSE1,45\nBCS3,60\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1']);

        $this->assertSame([['class_code' => 'BSE1', 'student_count' => 45]], $result->matched);
        $this->assertSame(['BCS3'], $result->unmatched);
    }

    public function test_headerless_two_column_file_is_treated_as_class_code_and_count(): void
    {
        $csv = "BSE1,45\nBSE2,38\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1', 'BSE2']);

        $this->assertContains(['class_code' => 'BSE1', 'student_count' => 45], $result->matched);
        $this->assertContains(['class_code' => 'BSE2', 'student_count' => 38], $result->matched);
    }

    public function test_headerless_single_column_file_is_treated_as_per_student_rows(): void
    {
        $csv = "BSE1\nBSE1\nBSE2\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1', 'BSE2']);

        $this->assertContains(['class_code' => 'BSE1', 'student_count' => 2], $result->matched);
        $this->assertContains(['class_code' => 'BSE2', 'student_count' => 1], $result->matched);
    }

    public function test_case_and_variant_headers_are_matched(): void
    {
        $csv = "Class,Student Count\nBSE1,45\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $result = (new RosterImporter)->parse($file, ['BSE1']);

        $this->assertSame([['class_code' => 'BSE1', 'student_count' => 45]], $result->matched);
    }
}
