<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ReportBarsComponentTest extends TestCase
{
    protected function render(array $rows, string $attributes = ''): string
    {
        return Blade::render('<x-report-bars :rows="$rows" '.$attributes.' />', ['rows' => $rows]);
    }

    public function test_horizontal_bar_widths_are_proportional_to_the_largest_value_from_zero(): void
    {
        $html = $this->render([
            ['label' => 'Big', 'value' => 200, 'text' => '200'],
            ['label' => 'Half', 'value' => 100, 'text' => '100'],
            ['label' => 'Quarter', 'value' => 50, 'text' => '50'],
            ['label' => 'None', 'value' => 0, 'text' => '0'],
        ]);

        $this->assertStringContainsString('style="width: 100%;"', $html);
        $this->assertStringContainsString('style="width: 50%;"', $html);
        $this->assertStringContainsString('style="width: 25%;"', $html);
        $this->assertStringContainsString('style="width: 0%;"', $html);
        // Every bar has its value written beside it.
        foreach (['Big', 'Half', 'Quarter', 'None'] as $label) {
            $this->assertStringContainsString('>'.$label.'</td>', $html);
        }
        $this->assertStringContainsString('<td class="rb-val">200</td>', $html);
        $this->assertStringContainsString('<td class="rb-val">0</td>', $html);
    }

    public function test_column_heights_are_proportional_and_the_value_label_is_above_each_bar(): void
    {
        $html = $this->render([
            ['label' => 'Oct', 'value' => 400, 'text' => '400'],
            ['label' => 'Nov', 'value' => 100, 'text' => '100'],
        ], 'orientation="columns" :height="100"');

        $this->assertStringContainsString('height: 100px;', $html);
        $this->assertStringContainsString('height: 25px;', $html);
        $this->assertStringContainsString('<td class="rb-cval">400</td>', $html);
        $this->assertStringContainsString('<td class="rb-clabel">Nov</td>', $html);
        $this->assertLessThan(strpos($html, 'rb-ccell'), strpos($html, 'rb-cval'));
    }

    public function test_the_output_uses_no_flex_or_grid_so_the_pdf_matches_the_page(): void
    {
        $html = $this->render([['label' => 'A', 'value' => 1, 'text' => '1']])
            .$this->render([['label' => 'A', 'value' => 1, 'text' => '1']], 'orientation="columns"');

        $this->assertDoesNotMatchRegularExpression('/flex|grid|<script|<svg|<canvas/i', $html);
    }

    public function test_only_a_flagged_row_gets_the_warning_colour(): void
    {
        $html = $this->render([
            ['label' => 'New', 'value' => 5, 'text' => '5'],
            ['label' => 'Old', 'value' => 9, 'text' => '9', 'warn' => true],
        ]);

        $this->assertSame(1, substr_count($html, 'rb-bar warn'));
    }

    public function test_no_rows_or_all_zero_rows_show_the_empty_state(): void
    {
        $this->assertStringContainsString('No data yet', $this->render([]));
        $this->assertStringNotContainsString('<table', $this->render([]));

        $zeros = $this->render([['label' => 'A', 'value' => 0, 'text' => '0']]);
        $this->assertStringContainsString('No data yet', $zeros);
        $this->assertStringNotContainsString('rb-bar', $zeros);
    }

    public function test_zero_can_be_a_real_answer_and_a_missing_value_draws_no_bar(): void
    {
        $html = $this->render([
            ['label' => 'HOD', 'value' => 0, 'text' => '0 days'],
            ['label' => 'Dean', 'value' => null, 'text' => 'No completed claims'],
        ], ':empty-when-zero="false"');

        $this->assertStringNotContainsString('No data yet', $html);
        $this->assertStringContainsString('No completed claims', $html);
        $this->assertSame(2, substr_count($html, 'style="width: 0%;"'));

        $this->assertStringContainsString('No data yet', $this->render([['label' => 'Dean', 'value' => null, 'text' => 'x']], ':empty-when-zero="false"'));
    }
}
