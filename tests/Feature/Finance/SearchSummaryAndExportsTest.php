<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\FinanceOverviewBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance search, summary and CSV exports. "Today" is 15 Nov 2026.
 */
class SearchSummaryAndExportsTest extends TestCase
{
    use RefreshDatabase;

    protected User $finance;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');

        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);

        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(string $name, string $dept = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $dept, 'name' => $name, 'qualification' => 'Bachelors']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function claim(User $lecturer, string $status, array $attributes = [], ?string $paymentRef = null, ?User $financeBy = null): Claim
    {
        $this->seq++;

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026',
            'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update($attributes + [
            'status' => $status,
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi', 'account_number_snapshot' => '1234567890',
            'total_hours' => 5, 'total_amount' => 40000,
            'reference' => sprintf('CLM-2026-10-%04d', $this->seq),
            'submitted_at' => '2026-11-05 08:00:00',
        ]);

        $approval = fn (ApprovalStage $stage, ?string $ref, ?string $at = '2026-11-08 08:00:00', ?User $by = null, ApprovalDecision $d = ApprovalDecision::Approved, ?string $pay = null) => ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => ($by ?? User::factory()->create(['role' => UserRole::Hod]))->id,
            'stage' => $stage, 'decision' => $d, 'decided_at' => $at, 'reference' => $ref, 'payment_reference' => $pay,
        ]);

        if ($status !== 'submitted') {
            $approval(ApprovalStage::Hod, sprintf('APR-HOD-%04d', $this->seq));
        }
        if (in_array($status, ['dean_approved', 'paid'], true) || ($status === 'rejected' && $financeBy)) {
            $approval(ApprovalStage::Dean, sprintf('APR-DEAN-%04d', $this->seq), '2026-11-09 08:00:00');
        }

        if ($status === 'dean_approved') {
            ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Finance, 'decision' => null]);
        }
        if ($status === 'paid') {
            $approval(ApprovalStage::Finance, null, $attributes['paid_at'] ?? '2026-11-10 09:00:00', $financeBy ?? $this->finance, pay: $paymentRef ?? 'PV-DEFAULT');
        }
        if ($status === 'rejected' && $financeBy) {
            $approval(ApprovalStage::Finance, null, '2026-11-10 09:00:00', $financeBy, ApprovalDecision::Rejected);
        }

        return $claim->fresh();
    }

    protected function csv($response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'the file starts with a UTF-8 BOM');

        return array_map('str_getcsv', array_filter(explode("\n", substr($content, 3))));
    }

    // Search

    public function test_the_queue_finds_a_claim_by_name_and_reference_partial_and_case_insensitive(): void
    {
        $enock = $this->claim($this->lecturer('Enock Nkhoma'), 'dean_approved');
        $grace = $this->claim($this->lecturer('Grace Banda'), 'dean_approved');

        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => 'NKHO']))
            ->assertOk()->assertSee($enock->reference)->assertDontSee($grace->reference);
        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => strtolower($grace->reference)]))
            ->assertOk()->assertSee($grace->reference)->assertDontSee($enock->reference);
    }

    public function test_history_finds_a_claim_by_approval_id_and_payment_reference(): void
    {
        $a = $this->claim($this->lecturer('Enock Nkhoma'), 'paid', ['paid_at' => '2026-11-10 09:00:00'], 'PV-2026-0142');
        $b = $this->claim($this->lecturer('Grace Banda'), 'paid', ['paid_at' => '2026-11-10 09:00:00'], 'PV-2026-0999');

        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['q' => 'pv-2026-014']))
            ->assertOk()->assertSee($a->reference)->assertDontSee($b->reference);
        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['q' => 'apr-dean-000'.$b->id]))
            ->assertOk()->assertSee($b->reference)->assertDontSee($a->reference);
    }

    public function test_wildcards_are_literal_and_the_empty_message_is_escaped(): void
    {
        $claim = $this->claim($this->lecturer('Enock Nkhoma'), 'dean_approved');

        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => '%']))->assertSee('No claims match "%".', false);
        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => 'CLM-2026-10-000_']))->assertDontSee($claim->reference);
        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => '<script>alert(1)</script>']))
            ->assertSee('No claims match "&lt;script&gt;alert(1)&lt;/script&gt;".', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['q' => '<b>x</b>']))
            ->assertSee('No claims match "&lt;b&gt;x&lt;/b&gt;".', false);
    }

    public function test_pagination_keeps_the_search_and_the_status_filter_applies_to_history(): void
    {
        foreach (range(1, 20) as $i) {
            $this->claim($this->lecturer("Searchable Person {$i}"), 'dean_approved');
        }

        $page = $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => 'searchable']))->assertOk()->assertSee('20 claims');
        $page->assertSee('q=searchable', false);
        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => 'searchable', 'page' => 2]))->assertSee('Page 2 of 2');

        $paid = $this->claim($this->lecturer('Paula Paid'), 'paid', ['paid_at' => '2026-11-10 09:00:00']);
        $rejected = $this->claim($this->lecturer('Rita Rejected'), 'rejected', financeBy: $this->finance);

        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['status' => 'paid']))
            ->assertSee($paid->reference)->assertDontSee($rejected->reference);
        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['status' => 'rejected']))
            ->assertSee($rejected->reference)->assertDontSee($paid->reference);
        $this->actingAs($this->finance)->get(route('finance.approvals.history', ['status' => 'rejected', 'q' => 'paula']))
            ->assertSee('No claims match "paula".', false);
    }

    // Access

    public function test_other_roles_get_403_on_every_finance_route(): void
    {
        $routes = [
            route('finance.approvals', ['q' => 'a']),
            route('finance.approvals.history', ['q' => 'a', 'status' => 'paid']),
            route('finance.exports.paymentRun'),
            route('finance.exports.paid', ['from' => '2026-11-01', 'to' => '2026-11-15']),
        ];

        foreach ([UserRole::Hod, UserRole::Dean, UserRole::Lecturer, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role, 'department_code' => 'CS', 'school_code' => 'SCI']);

            foreach ($routes as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
    }

    // Payment run

    public function test_the_payment_run_has_only_dean_approved_unpaid_claims_with_the_expected_columns(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma', 'CS');
        $ready = $this->claim($lecturer, 'dean_approved', ['total_amount' => 40000.5, 'total_hours' => 5]);
        $ready2 = $this->claim($this->lecturer('Grace Banda', 'IS'), 'dean_approved', ['bank_name_snapshot' => 'Standard Bank', 'account_number_snapshot' => '0099887766']);
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-10 09:00:00']);
        $this->claim($lecturer, 'rejected');
        $this->claim($lecturer, 'hod_approved');
        $this->claim($lecturer, 'submitted');

        $response = $this->actingAs($this->finance)->get(route('finance.exports.paymentRun'))->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename=payment-run-2026-11-15.csv');

        $rows = $this->csv($response);

        $this->assertSame(['Claim reference', 'Lecturer', 'Department', 'School', 'Period', 'Hours', 'Amount', 'Bank name', 'Account number', 'HOD approval ID', 'Dean approval ID'], $rows[0]);
        $this->assertCount(3, $rows, 'header plus the two Dean-approved claims');

        $byRef = collect(array_slice($rows, 1))->keyBy(0);
        $this->assertEqualsCanonicalizing([$ready->reference, $ready2->reference], $byRef->keys()->all());

        $row = $byRef[$ready->reference];
        $this->assertSame('Enock Nkhoma', $row[1]);
        $this->assertSame('Computer Science', $row[2]);
        $this->assertSame('School of Science', $row[3]);
        $this->assertSame('October 2026', $row[4]);
        $this->assertSame('5.00', $row[5]);
        $this->assertSame('40000.50', $row[6]);
        $this->assertSame('National Bank of Malawi', $row[7]);
        // An all-digit account number is written so Excel keeps it as text.
        $this->assertSame('="1234567890"', $row[8]);
        $this->assertSame('APR-HOD-'.sprintf('%04d', $ready->id), $row[9]);
        $this->assertSame('APR-DEAN-'.sprintf('%04d', $ready->id), $row[10]);

        $this->assertSame('="0099887766"', $byRef[$ready2->reference][8]);   // leading zeros kept
    }

    public function test_text_cells_are_neutralised_against_formula_injection_but_amounts_are_numbers(): void
    {
        $this->claim($this->lecturer("=cmd|' /C calc'!A0"), 'dean_approved', [
            'bank_name_snapshot' => '+SUM(1)', 'account_number_snapshot' => '@evil', 'total_amount' => 1234567.8,
        ]);

        $row = $this->csv($this->actingAs($this->finance)->get(route('finance.exports.paymentRun')))[1];

        $this->assertSame("'=cmd|' /C calc'!A0", $row[1]);
        $this->assertSame("'+SUM(1)", $row[7]);
        $this->assertSame("'@evil", $row[8]);
        // Amounts: two decimals, no thousands separator, never prefixed.
        $this->assertSame('1234567.80', $row[6]);
    }

    public function test_the_payment_run_for_no_claims_is_just_the_header(): void
    {
        $rows = $this->csv($this->actingAs($this->finance)->get(route('finance.exports.paymentRun')));

        $this->assertCount(1, $rows);
    }

    // Paid report

    public function test_the_paid_report_uses_the_blantyre_date_range_including_the_boundary(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma');
        $lateOct = $this->claim($lecturer, 'paid', ['paid_at' => '2026-10-31 21:30:00'], 'PV-OCT');   // 23:30 on 31 Oct in Blantyre
        $earlyNov = $this->claim($lecturer, 'paid', ['paid_at' => '2026-10-31 23:30:00'], 'PV-NOV');  // 01:30 on 1 Nov in Blantyre
        $lastEvening = $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-15 21:30:00'], 'PV-LAST'); // 23:30 on 15 Nov
        $nextDay = $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-15 22:30:00'], 'PV-NEXT');   // 00:30 on 16 Nov
        $this->claim($lecturer, 'dean_approved');

        $november = $this->actingAs($this->finance)->get(route('finance.exports.paid', ['from' => '2026-11-01', 'to' => '2026-11-15']))->assertOk();
        $november->assertHeader('Content-Disposition', 'attachment; filename=paid-2026-11-01-to-2026-11-15.csv');
        $rows = $this->csv($november);

        $this->assertSame(['Claim reference', 'Lecturer', 'Department', 'Period', 'Hours', 'Amount', 'Payment reference', 'Paid date'], $rows[0]);
        $refs = collect(array_slice($rows, 1))->pluck(0)->all();
        $this->assertEqualsCanonicalizing([$earlyNov->reference, $lastEvening->reference], $refs);

        $row = collect(array_slice($rows, 1))->firstWhere(0, $earlyNov->reference);
        $this->assertSame('PV-NOV', $row[6]);
        $this->assertSame('01 Nov 2026', $row[7]);   // the Blantyre date, not the UTC one
        $this->assertSame('40000.00', $row[5]);

        $october = collect(array_slice($this->csv($this->actingAs($this->finance)->get(route('finance.exports.paid', ['from' => '2026-10-01', 'to' => '2026-10-31']))), 1))->pluck(0)->all();
        $this->assertSame([$lateOct->reference], $october);
    }

    public function test_the_paid_report_defaults_to_the_current_month_to_date(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma');
        $thisMonth = $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-03 09:00:00']);
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-10-20 09:00:00']);

        $response = $this->actingAs($this->finance)->get(route('finance.exports.paid'))->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename=paid-2026-11-01-to-2026-11-15.csv');

        $this->assertSame([$thisMonth->reference], collect(array_slice($this->csv($response), 1))->pluck(0)->all());
    }

    public function test_invalid_and_oversized_ranges_are_rejected(): void
    {
        $this->actingAs($this->finance)->from(route('finance.approvals'))
            ->get(route('finance.exports.paid', ['from' => '2026-11-10', 'to' => '2026-11-01']))
            ->assertRedirect(route('finance.approvals'))
            ->assertSessionHasErrors(['to' => 'The end date cannot be before the start date.']);
        $this->actingAs($this->finance)->get(route('finance.exports.paid', ['from' => 'not-a-date', 'to' => '2026-11-01']))
            ->assertSessionHasErrors('from');
        // 367 days inclusive is one too many; 366 is the limit.
        $this->actingAs($this->finance)->get(route('finance.exports.paid', ['from' => '2025-11-14', 'to' => '2026-11-15']))
            ->assertSessionHasErrors('to');
        $this->actingAs($this->finance)->get(route('finance.exports.paid', ['from' => '2025-11-15', 'to' => '2026-11-15']))
            ->assertOk();
    }

    // Summary

    public function test_the_summary_counts_awaiting_and_paid_this_and_last_month_by_department(): void
    {
        $cs = $this->lecturer('Cs Person', 'CS');
        $is = $this->lecturer('Is Person', 'IS');
        $this->claim($cs, 'dean_approved', ['total_amount' => 40000]);
        $this->claim($cs, 'dean_approved', ['total_amount' => 10000]);
        $this->claim($is, 'dean_approved', ['total_amount' => 24000]);
        $this->claim($cs, 'hod_approved', ['total_amount' => 99999]);  // not at Finance
        $this->claim($cs, 'paid', ['paid_at' => '2026-11-10 09:00:00', 'total_amount' => 30000]);
        $this->claim($is, 'paid', ['paid_at' => '2026-10-31 23:30:00', 'total_amount' => 20000]);   // November in Blantyre
        $this->claim($is, 'paid', ['paid_at' => '2026-10-31 21:30:00', 'total_amount' => 5000]);    // October
        $this->claim($cs, 'paid', ['paid_at' => '2026-09-20 09:00:00', 'total_amount' => 7000]);    // before last month

        $data = app(FinanceOverviewBuilder::class)->build();

        $this->assertSame(3, $data->awaitingCount);
        $this->assertSame(74000.0, $data->awaitingAmount);
        $this->assertSame(['label' => 'Nov 2026', 'amount' => 50000.0, 'count' => 2], $data->paidThisMonth);
        $this->assertSame(['label' => 'Oct 2026', 'amount' => 5000.0, 'count' => 1], $data->paidLastMonth);

        $byName = $data->departments->keyBy('name');
        $this->assertSame(['awaiting_count' => 2, 'awaiting_amount' => 50000.0, 'paid_count' => 1, 'paid_amount' => 30000.0], collect($byName['Computer Science'])->only(['awaiting_count', 'awaiting_amount', 'paid_count', 'paid_amount'])->all());
        $this->assertSame(1, $byName['Information Systems']['awaiting_count']);
        $this->assertSame(20000.0, $byName['Information Systems']['paid_amount']);

        $this->actingAs($this->finance)->get(route('finance.approvals'))
            ->assertOk()
            ->assertSee('MWK 74,000.00', false)
            ->assertSee('Download payment run (CSV)')
            ->assertSee('Download paid report (CSV)');
    }

    public function test_the_summary_ignores_the_search_and_an_empty_system_renders(): void
    {
        $this->actingAs($this->finance)->get(route('finance.approvals'))->assertOk()
            ->assertSee('MWK 0.00')
            ->assertSee('Nothing is awaiting payment and nothing has been paid this month.');

        $this->claim($this->lecturer('Enock Nkhoma'), 'dean_approved', ['total_amount' => 40000]);

        $this->actingAs($this->finance)->get(route('finance.approvals', ['q' => 'zzz-no-match']))
            ->assertOk()->assertSee('MWK 40,000.00', false)->assertSee('No claims match');
    }

    public function test_the_query_count_stays_flat_as_claims_grow(): void
    {
        $lecturers = collect(range(1, 5))->map(fn ($i) => $this->lecturer("Lecturer {$i}", $i % 2 ? 'CS' : 'IS'));
        $this->claim($lecturers[0], 'dean_approved');

        DB::enableQueryLog();
        $this->actingAs($this->finance)->get(route('finance.approvals'))->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 19) as $i) {
            $this->claim($lecturers[$i % 5], $i % 3 === 0 ? 'paid' : 'dean_approved', ['paid_at' => '2026-11-12 09:00:00']);
        }

        DB::flushQueryLog();
        $this->actingAs($this->finance)->get(route('finance.approvals'))->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, 'queries must not grow with the number of claims');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function accountNumbers(): array
    {
        return [
            'ten digits with leading zeros' => ['0012345678', '="0012345678"'],
            'fourteen digits' => ['12345678901234', '="12345678901234"'],
            'mixed with symbols and a letter' => ['12-345 X', '12-345 X'],
            'a hostile formula' => ["=cmd|' /C calc'!A0", "'=cmd|' /C calc'!A0"],
            'a plus sign' => ['+265999', "'+265999"],
            'digits with a space' => ['1234 5678', '1234 5678'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('accountNumbers')]
    public function test_only_an_all_digit_account_number_takes_the_text_formula_form(string $account, string $expected): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'dean_approved', ['account_number_snapshot' => $account]);

        $row = $this->csv($this->actingAs($this->finance)->get(route('finance.exports.paymentRun')))[1];

        $this->assertSame($expected, $row[8]);
    }

    public function test_the_text_formula_form_is_only_used_for_the_account_column(): void
    {
        // A purely numeric bank name or lecturer name is not an account number.
        $this->claim($this->lecturer('123456'), 'dean_approved', ['bank_name_snapshot' => '987654', 'account_number_snapshot' => '1111']);

        $row = $this->csv($this->actingAs($this->finance)->get(route('finance.exports.paymentRun')))[1];

        $this->assertSame('123456', $row[1]);
        $this->assertSame('987654', $row[7]);
        $this->assertSame('="1111"', $row[8]);
    }
}
