<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use App\Services\ClaimVerification;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The tidy claim form (only dates with entries) and the QR verification
 * link and page. Rendered through the same Blade view the PDF uses.
 */
class ClaimVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected const NAME = 'Grace Phiri';

    protected const ACCOUNT = '1234567890';

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<int, array<string, mixed>>  $sessions
     */
    protected function claim(string $status = 'submitted', array $sessions = [], array $attributes = []): Claim
    {
        $this->seq++;

        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => self::NAME, 'department_code' => 'CS', 'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri',
            'account_number' => self::ACCOUNT, 'account_holder_name' => self::NAME,
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026', 'status' => 'draft',
        ]);

        foreach ($sessions as $session) {
            $claim->sessions()->create($session + [
                'source' => 'timetable', 'activity_type' => 'teaching', 'module_code' => 'CS101', 'class_code' => 'BSE1',
                'hours' => 2, 'confirmed' => true,
            ]);
        }

        Claim::whereKey($claim->id)->update($attributes + [
            'status' => $status,
            'reference' => $status === 'draft' ? null : sprintf('CLM-2026-08-%04d', $this->seq),
            'submitted_at' => '2026-11-05 08:00:00',
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000, 'scripts_per_hour_snapshot' => 6,
            'bank_name_snapshot' => 'National Bank of Malawi', 'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => self::ACCOUNT, 'account_holder_name_snapshot' => self::NAME,
            'total_hours' => 5, 'total_amount' => 40000,
        ]);

        return $claim->fresh();
    }

    protected function render(Claim $claim): string
    {
        return view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
    }

    protected function signed(Claim $claim): string
    {
        return app(ClaimVerification::class)->url($claim);
    }

    // Tidy

    public function test_only_dates_with_a_session_are_listed_and_empty_weeks_are_dropped(): void
    {
        $claim = $this->claim('submitted', [
            ['session_date' => '2026-08-03', 'day' => 'Monday'],
            ['session_date' => '2026-08-05', 'day' => 'Wednesday'],
            ['session_date' => '2026-08-21', 'day' => 'Friday'],
        ]);

        $html = $this->render($claim);

        foreach (['03/08/2026', '05/08/2026', '21/08/2026', 'WEEK 03/08', 'WEEK 17/08'] as $shown) {
            $this->assertStringContainsString($shown, $html);
        }

        foreach (['04/08/2026', '06/08/2026', '07/08/2026', '17/08/2026', 'WEEK 10/08', 'WEEK 24/08'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }

        // Two weeks, two heading rows; no blank date cells.
        $this->assertSame(2, substr_count($html, 'WEEK '));
        $this->assertDoesNotMatchRegularExpression('/<td class="date-cell">\s*<\/td>/', $html);
    }

    public function test_a_single_session_claim_is_a_one_row_table(): void
    {
        $html = $this->render($this->claim('submitted', [['session_date' => '2026-08-12', 'day' => 'Wednesday']]));

        $this->assertSame(1, substr_count($html, 'WEEK '));
        $this->assertSame(1, substr_count($html, '<td class="date-cell">'));
        $this->assertStringContainsString('12/08/2026', $html);
    }

    public function test_two_sessions_on_one_date_are_one_row_with_summed_hours(): void
    {
        $html = $this->render($this->claim('submitted', [
            ['session_date' => '2026-08-12', 'day' => 'Wednesday', 'hours' => 2],
            ['session_date' => '2026-08-12', 'day' => 'Wednesday', 'hours' => 1.5, 'class_code' => 'BIS2'],
        ]));

        $this->assertSame(1, substr_count($html, '12/08/2026'));
        $this->assertMatchesRegularExpression('/12\/08\/2026<\/td>\s*<td>3\.5<\/td>/', $html);
    }

    public function test_a_weekend_session_is_listed(): void
    {
        $html = $this->render($this->claim('submitted', [['session_date' => '2026-08-15', 'day' => 'Saturday']]));

        $this->assertStringContainsString('15/08/2026', $html);
        $this->assertStringContainsString('WEEK 10/08', $html);
    }

    public function test_a_claim_with_duties_and_no_sessions_still_renders(): void
    {
        $claim = $this->claim('submitted', [
            ['source' => 'manual', 'activity_type' => 'consultation', 'hours' => 3, 'description' => 'Student consultation', 'module_code' => null, 'class_code' => null],
        ]);

        $html = $this->render($claim);

        $this->assertStringNotContainsString('WEEK ', $html);
        $this->assertStringContainsString('Consultation, Student consultation', $html);
        $this->assertStringContainsString('No. of Hours', $html);
    }

    public function test_marking_and_invigilation_rows_are_unchanged(): void
    {
        $manual = ['source' => 'manual', 'module_code' => null, 'class_code' => null];
        $claim = $this->claim('submitted', [
            ['session_date' => '2026-08-03', 'day' => 'Monday'],
            $manual + ['activity_type' => 'marking', 'script_count' => 10, 'hours' => 0],
            $manual + ['activity_type' => 'marking', 'script_count' => 10, 'hours' => 0],
            $manual + ['activity_type' => 'marking', 'script_count' => 10, 'hours' => 0],
            $manual + ['activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-08-20', 'hours' => 3],
            $manual + ['activity_type' => 'consultation', 'hours' => 1, 'description' => 'Advice'],
        ]);

        $html = $this->render($claim);

        $this->assertStringContainsString('5 hours', $html);
        $this->assertStringContainsString('(30 scripts marked)', $html);
        $this->assertStringContainsString('20/08/2026', $html);
        $this->assertStringContainsString('Consultation, Advice', $html);
    }

    public function test_weeks_sit_two_per_row_in_order_and_an_odd_last_week_leaves_an_empty_cell(): void
    {
        $html = $this->render($this->claim('submitted', [
            ['session_date' => '2026-08-03', 'day' => 'Monday'],
            ['session_date' => '2026-08-10', 'day' => 'Monday'],
            ['session_date' => '2026-08-17', 'day' => 'Monday'],
        ]));

        $this->assertSame(2, substr_count($html, '<td class="left">'));
        $this->assertSame(2, substr_count($html, '<td class="right">'));
        $this->assertSame(1, substr_count($html, '<td class="right"></td>'));

        $positions = [strpos($html, 'WEEK 03/08'), strpos($html, 'WEEK 10/08'), strpos($html, 'WEEK 17/08')];
        $this->assertSame($positions, collect($positions)->sort()->values()->all());
    }

    public function test_made_up_of_leaves_out_components_that_are_zero(): void
    {
        $manual = ['source' => 'manual', 'module_code' => null, 'class_code' => null];
        $html = $this->render($this->claim('submitted', [
            ['session_date' => '2026-08-03', 'day' => 'Monday', 'hours' => 2],
            $manual + ['activity_type' => 'marking', 'script_count' => 30, 'hours' => 0],
        ]));

        $this->assertStringContainsString('Made up of: teaching 2 hours, marking 5 hours', $html);
        $this->assertStringNotContainsString('ODeL 0', $html);
        $this->assertStringNotContainsString('invigilation 0', $html);
    }

    public function test_totals_are_the_frozen_figures_and_match_the_listed_days(): void
    {
        $claim = $this->claim('submitted', [
            ['session_date' => '2026-08-03', 'day' => 'Monday', 'hours' => 2],
            ['session_date' => '2026-08-10', 'day' => 'Monday', 'hours' => 3],
        ]);

        $data = app(ClaimDocumentBuilder::class)->build($claim);
        $html = view('documents.claim-form', ['data' => $data])->render();

        $listed = $data->weeks->flatMap(fn ($w) => $w['days'])->sum('hours');
        $this->assertEquals(5.0, $listed);
        $this->assertEquals(5.0, $data->summary->totalHours);
        $this->assertEquals(40000.0, $data->summary->totalAmount);
        $this->assertEquals(8000.0, $data->summary->ratePerHour);
        $this->assertStringContainsString('<strong>5 hours</strong>', $html);
        $this->assertStringContainsString('K 40,000.00', $html);
        $this->assertStringContainsString('K 8,000.00', $html);
    }

    // QR in the form

    public function test_the_qr_is_on_submitted_approved_and_paid_forms_and_not_on_a_draft(): void
    {
        foreach (['submitted', 'hod_approved', 'dean_approved', 'paid', 'rejected'] as $status) {
            $html = $this->render($this->claim($status, [['session_date' => '2026-08-03', 'day' => 'Monday']]));

            $this->assertStringContainsString('Scan to verify this claim', $html, $status);
            $this->assertStringContainsString('data:image/png;base64,', $html, $status);
        }

        $draft = $this->claim('draft', [['session_date' => '2026-08-03', 'day' => 'Monday']]);
        $this->assertNull(app(ClaimVerification::class)->qrDataUri($draft));
        $this->assertStringNotContainsString('Scan to verify', $this->render($draft));
    }

    public function test_the_qr_image_encodes_exactly_the_signed_route(): void
    {
        $claim = $this->claim('paid');
        $service = app(ClaimVerification::class);
        $url = $service->url($claim);

        $this->assertTrue(URL::hasValidSignature(request()->create($url)));
        $this->assertStringContainsString('/verify/'.$claim->reference, $url);
        $this->assertStringNotContainsString('expires=', $url);

        // Compare the drawn PNG module by module against the encoder's matrix.
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $png = base64_decode(substr($service->qrDataUri($claim), strlen('data:image/png;base64,')));
        $image = imagecreatefromstring($png);
        $cell = 6;
        $quiet = 4;

        $this->assertSame(($matrix->getWidth() + 2 * $quiet) * $cell, imagesx($image));

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $px = imagecolorsforindex($image, imagecolorat($image, ($x + $quiet) * $cell + 3, ($y + $quiet) * $cell + 3));
                $this->assertSame($matrix->get($x, $y) === 1 ? 0 : 255, $px['red'], "module {$x},{$y}");
            }
        }
    }

    public function test_building_the_qr_runs_no_queries(): void
    {
        $claim = $this->claim('paid');
        DB::flushQueryLog();
        DB::enableQueryLog();

        app(ClaimVerification::class)->qrDataUri($claim);

        $this->assertCount(0, DB::getQueryLog());
    }

    // The verification page

    public function test_each_lifecycle_state_shows_its_plain_status(): void
    {
        $expect = [
            'submitted' => 'Submitted, with the Head of Department',
            'hod_approved' => 'Approved by the Head of Department, with the Dean',
            'dean_approved' => 'Approved for payment, with Finance',
            'rejected' => 'Rejected',
        ];

        foreach ($expect as $status => $words) {
            $claim = $this->claim($status);

            $this->get($this->signed($claim))->assertOk()
                ->assertSee($claim->reference)->assertSee('August 2026')->assertSee($words)
                ->assertDontSee('Paid on');
        }
    }

    public function test_a_paid_claim_shows_its_paid_date_in_blantyre_time(): void
    {
        // 23:30 UTC on the 10th is 01:30 on the 11th in Blantyre.
        $claim = $this->claim('paid', [], ['paid_at' => '2026-11-10 23:30:00']);

        $this->get($this->signed($claim))->assertOk()
            ->assertSee('Paid')->assertSee('Paid on')->assertSee('11 Nov 2026');
    }

    public function test_the_page_shows_nothing_beyond_the_five_allowed_things(): void
    {
        $claim = $this->claim('paid', [['session_date' => '2026-08-03', 'day' => 'Monday']], ['paid_at' => '2026-11-10 09:00:00']);

        $html = $this->get($this->signed($claim))->assertOk()->getContent();

        foreach ([self::NAME, 'Grace', self::ACCOUNT, 'National Bank', 'Chichiri', '40,000', '40000', '8,000', 'Computer', 'CS101', 'BSE1', 'hours', 'Comment'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html, "page leaks {$forbidden}");
        }

        $this->assertStringContainsString('Malawi University of Business and Applied Sciences', $html);
        $this->assertStringNotContainsString('https://', str_replace(['</html>'], '', preg_replace('/<a [^>]*>/', '', $html)), 'no third-party assets');
    }

    public function test_noindex_and_no_store_headers_and_meta(): void
    {
        $claim = $this->claim('submitted');
        $response = $this->get($this->signed($claim))->assertOk();

        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $response->assertSee('name="viewport"', false);
    }

    public function test_every_failure_is_the_same_neutral_page(): void
    {
        $claim = $this->claim('submitted');
        $draft = $this->claim('draft');
        $good = $this->signed($claim);

        $unknown = URL::signedRoute('claims.verify', ['reference' => 'CLM-2026-08-9999']);
        $draftSigned = URL::signedRoute('claims.verify', ['reference' => 'CLM-DRAFT']);
        $tampered = preg_replace('/signature=[a-f0-9]+/', 'signature='.str_repeat('0', 64), $good);
        $altered = str_replace($claim->reference, 'CLM-2026-08-0002', $good);
        $unsigned = route('claims.verify', ['reference' => $claim->reference]);

        $bodies = [];
        foreach ([$unknown, $draftSigned, $tampered, $altered, $unsigned] as $url) {
            $response = $this->get($url)->assertNotFound()->assertSee('This claim could not be verified');
            $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
            $bodies[] = $response->getContent();
        }

        $this->assertCount(1, array_unique($bodies), 'every failure renders the identical page');
        $this->assertStringNotContainsString($claim->reference, $bodies[0]);
        $this->assertNull($draft->reference);
    }

    public function test_a_signed_link_for_a_real_draft_reference_does_not_verify(): void
    {
        $claim = $this->claim('submitted');
        // A claim sent back to draft state cannot be verified even with a valid signature.
        Claim::whereKey($claim->id)->update(['status' => 'draft']);

        $this->get($this->signed($claim))->assertNotFound()->assertSee('This claim could not be verified')->assertDontSee($claim->reference);
    }

    public function test_the_page_needs_no_login_and_is_throttled(): void
    {
        $url = $this->signed($this->claim('submitted'));

        foreach (range(1, 30) as $i) {
            $this->get($url)->assertOk();
        }

        $this->get($url)->assertStatus(429);
    }

    public function test_the_page_costs_one_query(): void
    {
        $url = $this->signed($this->claim('paid', [], ['paid_at' => '2026-11-10 09:00:00']));
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get($url)->assertOk();

        $this->assertLessThanOrEqual(1, count(DB::getQueryLog()));
    }
}
