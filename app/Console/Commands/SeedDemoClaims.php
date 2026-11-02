<?php

namespace App\Console\Commands;

use App\Enums\ApprovalStage;
use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\Module;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\User;
use App\Services\AuditLog;
use App\Services\ClaimDay;
use App\Services\ClaimDecisionService;
use App\Services\ClaimSessionExpander;
use App\Services\ClaimSubmissionService;
use App\Services\MarkingHours;
use App\Services\NonTeachingPeriods;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Demo data for the School of Science and Technology. Everything is built
 * through the real services (submission, decisions, rate rules, reference
 * generators), with the clock set to the moment each step "happened", so the
 * claims, approvals, references, snapshots and totals are exactly what the app
 * itself would have produced. Nothing is mailed, no timetable API is called,
 * and no semester, rate or existing user or claim is created or changed.
 *
 * Demo users are flagged by their e-mail domain (@demo.test), which is also
 * how --remove finds them. The random seed is fixed, so a given database and
 * clock always gives the same demo.
 */
class SeedDemoClaims extends Command
{
    protected $signature = 'claims:seed-demo
        {--remove : Delete the demo users and claims this command created}
        {--force : Allow running in production}
        {--dry-run : Print what would be created or removed, and write nothing}';

    protected $description = 'Build (or with --remove, delete) demo part-time lecturers and claims for the School of Science and Technology';

    public const SEED = 20261102;

    public const SCHOOL_CODE = 'SOST';

    public const DEMO_DOMAIN = '@demo.test';

    public const PASSWORD = 'password';

    protected const TZ = 'Africa/Blantyre';

    protected const YEAR_LABEL = '2025/2026';

    protected const PROFILES = ['heavy', 'medium', 'light'];

    protected const TIMES = [['08:00', '10:00'], ['10:30', '12:30'], ['14:00', '16:00']];

    protected const BANKS = [
        ['National Bank of Malawi', 'Blantyre Main'],
        ['Standard Bank', 'Chichiri'],
        ['FDH Bank', 'Blantyre City'],
        ['NBS Bank', 'Limbe'],
        ['First Capital Bank', 'Blantyre Centre'],
    ];

    protected const TARGETS = [
        'finance_new' => ['state' => 'finance', 'age' => [0, 3]],
        'dean_new' => ['state' => 'dean', 'age' => [0, 5]],
        'hod_new' => ['state' => 'hod', 'age' => [0, 4]],
        'paid_new' => ['state' => 'paid', 'age' => [0, 1]],
        'hod_old' => ['state' => 'hod', 'age' => [8, 22]],
        'dean_old' => ['state' => 'dean', 'age' => [8, 22]],
        'finance_8' => ['state' => 'finance', 'age' => [8, 14]],
        'finance_15' => ['state' => 'finance', 'age' => [15, 30]],
    ];

    /**
     * The claims waiting more than 7 days: one per stage, plus a second one at
     * Finance so the backlog has both the 8 to 14 and the 15 plus day bands.
     * Kept to the first two departments so most September claims are still paid.
     */
    protected const STUCK = [
        ['hod_old', 'finance_15'],
        ['dean_old', 'finance_8'],
    ];

    protected const REJECTIONS = [
        'hod' => [
            'The hours claimed on some days do not match the timetable. Please check the dates and resubmit.',
            'One of the classes has no student count. Add it and send the claim again.',
            'The marking scripts figure looks too high for the class sizes. Please confirm the numbers.',
            'Two of the sessions fall on a public holiday. Remove them or explain why they were held.',
            'The invigilation dates overlap with your teaching hours. Please correct them.',
        ],
        'dean' => [
            'The total hours are higher than usual for this module load. Please explain and resubmit.',
            'The ODeL sessions are not supported by the module records. Please check them.',
            'Marking and teaching hours overlap on the same days. Please review the claim.',
        ],
        'finance' => [
            'The bank details on the claim could not be verified. Please check them and resubmit.',
            'The account holder name does not match the payroll record.',
        ],
    ];

    protected const APPROVAL_NOTES = [
        'hod' => [null, null, 'Checked against the timetable.', 'Verified with the class register.', 'Approved.'],
        'dean' => [null, null, 'Approved for payment.', 'Within the departmental budget.'],
        'finance' => [null, null, 'Paid by bank transfer.', 'Paid in the weekly payment run.'],
    ];

    protected Carbon $anchor;

    protected Carbon $cutoff;

    /** @var array<int, array{model: Semester, id: int, label: string, start: Carbon, end: Carbon}> */
    protected array $semesters = [];

    /** @var array<int, array{start: Carbon, end: Carbon, label: string}> */
    protected array $months = [];

    protected int $deadlineDay = 15;

    protected int $scriptsPerHour = 6;

    protected NonTeachingPeriods $nonTeaching;

    protected ?int $forcedDean = null;

    /** @var array<int, string> */
    protected array $skipped = [];

    /** @var array<int, string> */
    protected array $notes = [];

    /** @var array<string, int> */
    protected array $paymentCounters = [];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        // A dry run writes nothing, so it is the one thing allowed in production without --force.
        if (app()->environment('production') && ! $dry && ! $this->option('force')) {
            $this->error('Refusing to run in production without --force.');

            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove($dry) : $this->seed($dry);
    }

    // Seeding

    protected function seed(bool $dry): int
    {
        mt_srand(self::SEED);
        $this->skipped = [];
        $this->notes = [];
        $this->paymentCounters = [];

        $departments = $this->resolveWorld();

        if ($departments === null) {
            return self::FAILURE;
        }

        $people = $this->resolvePeople($departments);
        $plan = $this->planClaims($people);

        $this->line($dry ? 'DRY RUN, nothing will be written.' : 'Seeding demo data.');
        $this->printUsers($people);

        if ($dry) {
            $this->printSummary($this->planRows($plan), $plan);

            return self::SUCCESS;
        }

        $result = $this->writeDemo($people, $plan);
        $this->printSummary($result, $plan);

        return self::SUCCESS;
    }

    /**
     * Departments, semesters, the clock and the settings the story is built
     * on. Nothing is created: a missing semester or department is an error.
     *
     * @return \Illuminate\Support\Collection<int, Department>|null
     */
    protected function resolveWorld()
    {
        $departments = Department::query()->where('school_code', self::SCHOOL_CODE)->orderBy('code')->get();

        if ($departments->isEmpty()) {
            $this->error('No departments with school code '.self::SCHOOL_CODE.' were found.');

            return null;
        }

        $expander = app(ClaimSessionExpander::class);
        $all = Semester::query()->orderBy('id')->get();

        foreach ([1, 2] as $number) {
            $label = "Semester {$number} (".self::YEAR_LABEL.')';
            $row = $all->first(fn (Semester $s) => $s->fullLabel() === $label
                && $expander->parseDate($s->start_date) !== null
                && $expander->parseDate($s->end_date) !== null);

            if (! $row) {
                $this->error("The synced semester {$label} was not found. This command never creates semesters.");

                return null;
            }

            $this->semesters[$number] = [
                'model' => $row,
                'id' => (int) $row->external_id,
                'label' => $label,
                'start' => $this->day($expander->parseDate($row->start_date)),
                'end' => $this->day($expander->parseDate($row->end_date)),
            ];
        }

        $first = collect($this->semesters)->min(fn ($s) => $s['start']->getTimestamp());
        $last = collect($this->semesters)->max(fn ($s) => $s['end']->getTimestamp());
        $firstDay = Carbon::createFromTimestamp($first, self::TZ)->startOfMonth();
        $lastDay = Carbon::createFromTimestamp($last, self::TZ)->startOfDay();

        $this->months = [];

        for ($cursor = $firstDay->copy(); $cursor->lte($lastDay); $cursor->addMonthNoOverflow()) {
            $this->months[] = [
                'start' => $cursor->copy()->startOfMonth(),
                'end' => $cursor->copy()->endOfMonth()->startOfDay(),
                'label' => $cursor->format('F Y'),
            ];
        }

        // The story ends three days after the semesters, and never later than today.
        $semesterEnd = Carbon::createFromTimestamp($last, self::TZ)->startOfDay();
        $today = $this->day(ClaimDay::today());
        $this->anchor = $today->lt($semesterEnd->copy()->addDays(3)) ? $today : $semesterEnd->copy()->addDays(3);
        $limit = $this->anchor->copy()->endOfDay();
        $this->cutoff = now()->lt($limit) ? now()->copy()->setTimezone(self::TZ) : $limit;

        $this->deadlineDay = AppSetting::claimDeadlineDay();
        $this->scriptsPerHour = AppSetting::scriptsPerHour();
        $this->nonTeaching = app(NonTeachingPeriods::class);

        return $departments;
    }

    /**
     * The approvers (existing ones reused, missing ones planned) and the
     * three part-time lecturers of every department.
     *
     * @return array{departments: array<int, array<string, mixed>>, dean: array<string, mixed>, finance: array<string, mixed>, creates: array<int, array<string, mixed>>}
     */
    protected function resolvePeople($departments): array
    {
        $creates = [];

        $dean = User::query()->where('role', UserRole::Dean)->where('school_code', self::SCHOOL_CODE)
            ->orderByDesc('is_active')->orderBy('id')->first();
        $deanSpec = ['user' => $dean, 'name' => $dean?->name ?? 'Executive Dean'];

        if (! $dean) {
            $deanSpec['create'] = $creates[] = $this->userSpec('Executive Dean', 'dean.'.strtolower(self::SCHOOL_CODE), UserRole::Dean, ['school_code' => self::SCHOOL_CODE]);
        }

        $finance = User::query()->where('role', UserRole::Finance)->orderByDesc('is_active')->orderBy('id')->first();
        $financeSpec = ['user' => $finance, 'name' => $finance?->name ?? 'Finance Director'];

        if (! $finance) {
            $financeSpec['create'] = $creates[] = $this->userSpec('Finance Director', 'finance', UserRole::Finance);
        }

        $nextNumber = $this->highestPtNumber() + 1;
        $people = [];

        foreach ($departments->values() as $position => $department) {
            $code = $department->code;
            $hod = User::query()->where('role', UserRole::Hod)->where('department_code', $code)
                ->orderByDesc('is_active')->orderBy('id')->first();
            $hodSpec = ['user' => $hod, 'name' => $hod?->name ?? "HOD {$code}"];

            if (! $hod) {
                $hodSpec['create'] = $creates[] = $this->userSpec("HOD {$code}", 'hod.'.strtolower($code), UserRole::Hod, ['department_code' => $code]);
            }

            $existing = User::query()->where('role', UserRole::Lecturer)
                ->where('email', 'like', 'pt%.'.strtolower($code).self::DEMO_DOMAIN)
                ->orderBy('id')->get();
            $seeded = $existing->isNotEmpty() && Claim::query()->whereIn('lecturer_id', $existing->modelKeys())->exists();

            $pool = $this->contentPool($department);
            $lecturers = [];

            for ($k = 0; $k < 3; $k++) {
                $user = $existing->get($k);
                $number = $user ? (int) preg_replace('/^pt(\d+)\..*$/', '$1', $user->email) : $nextNumber++;
                $profile = self::PROFILES[($k + $position) % 3];
                $lecturer = $this->lecturerSpec($department, $number, $profile, $pool, $user);

                if (! $user) {
                    $creates[] = $lecturer['create'];
                }

                $lecturers[] = $lecturer;
            }

            $people[] = [
                'department' => $department,
                'position' => $position,
                'hod' => $hodSpec,
                'seeded' => $seeded,
                'lecturers' => $lecturers,
            ];
        }

        return ['departments' => $people, 'dean' => $deanSpec, 'finance' => $financeSpec, 'creates' => $creates];
    }

    protected function highestPtNumber(): int
    {
        return (int) User::query()->where('role', UserRole::Lecturer)->where('email', 'like', 'pt%'.self::DEMO_DOMAIN)->pluck('email')
            ->map(fn ($email) => (int) preg_replace('/^pt(\d+)\..*$/', '$1', $email))
            ->max();
    }

    /** @return array<string, mixed> */
    protected function userSpec(string $name, string $emailLocal, UserRole $role, array $extra = []): array
    {
        return [
            'name' => $name,
            'email' => $emailLocal.self::DEMO_DOMAIN,
            'role' => $role,
            'attributes' => [
                'name' => $name,
                'email' => $emailLocal.self::DEMO_DOMAIN,
                'password' => self::PASSWORD,
                'role' => $role,
                'is_active' => true,
            ] + $extra,
        ];
    }

    /**
     * Modules and class codes a department's lecturers teach, from the synced
     * reference tables, padded with generic ones when a department has few.
     *
     * @return array{modules: array<int, array{0: string, 1: string}>, classes: array<int, string>}
     */
    protected function contentPool(Department $department): array
    {
        $code = $department->code;
        $modules = Module::query()
            ->where(fn ($q) => $q->where('department_code', $code)->orWhere('department_id', $department->id))
            ->orderBy('code')->limit(24)->get(['code', 'name'])
            ->map(fn ($m) => [(string) $m->code, (string) $m->name])->all();

        for ($i = count($modules); $i < 10; $i++) {
            $modules[] = [$code.(200 + $i * 10), "{$code} Special Topic ".($i + 1)];
        }

        $classes = SchoolClass::query()->orderBy('code')->limit(40)->pluck('code')->map(fn ($c) => (string) $c)->all();

        for ($i = count($classes); $i < 6; $i++) {
            $classes[] = "{$code}-Y".($i % 4 + 1);
        }

        return ['modules' => $modules, 'classes' => $classes];
    }

    /** @return array<string, mixed> */
    protected function lecturerSpec(Department $department, int $number, string $profile, array $pool, ?User $existing): array
    {
        $code = $department->code;
        $qualification = $existing?->qualification ?? [Qualification::Masters, Qualification::Bachelors, Qualification::PhD][$number % 3];
        $odel = $existing ? (bool) $existing->teaches_odel : ($profile === 'heavy' || ($profile === 'medium' && $number % 2 === 0));
        $bank = self::BANKS[$number % count(self::BANKS)];
        $primary = $number % 2 === 0 ? 2 : 1;

        $slotCount = ['heavy' => 4, 'medium' => 3, 'light' => 1][$profile];
        $semClaims = match ($profile) {
            'heavy' => [1, 2],
            'medium' => [$primary],
            default => [],
        };

        $grid = [];

        foreach (range(1, 5) as $weekday) {
            foreach (array_keys(self::TIMES) as $timeIndex) {
                $grid[] = [$weekday, $timeIndex];
            }
        }

        $grid = $this->shuffle($grid);
        $modules = $pool['modules'];
        $offset = ($number * 3) % count($modules);
        $nextModule = function () use (&$modules, &$offset) {
            $module = $modules[$offset % count($modules)];
            $offset++;

            return $module;
        };

        $slots = [];

        for ($j = 0; $j < $slotCount; $j++) {
            [$weekday, $timeIndex] = array_shift($grid);
            $module = $nextModule();
            $slots[] = $this->slot($weekday, $timeIndex, $module, $pool['classes'], $number + $j, $profile === 'light' ? 3.0 : 2.0, ($number + $j) % 2 === 0 ? 2 : 1);
        }

        $semSlots = [];

        foreach ($semClaims as $sem) {
            [$weekday, $timeIndex] = array_shift($grid);
            $semSlots[$sem] = $this->slot($weekday, $timeIndex, $nextModule(), $pool['classes'], $number + $sem, 2.0, $sem);
        }

        $spec = [
            'number' => $number,
            'name' => "PT{$number}",
            'email' => "pt{$number}.".strtolower($code).self::DEMO_DOMAIN,
            'department' => $code,
            'profile' => $profile,
            'qualification' => $qualification,
            'odel' => $odel,
            'user' => $existing,
            'slots' => $slots,
            'sem_slots' => $semSlots,
            'sem_claims' => $semClaims,
        ];

        if (! $existing) {
            $spec['create'] = $this->userSpec("PT{$number}", "pt{$number}.".strtolower($code), UserRole::Lecturer, [
                'department_code' => $code,
                'qualification' => $qualification,
                'teaches_odel' => $odel,
                'bank_name' => $bank[0],
                'bank_branch' => $bank[1],
                'account_number' => '9'.str_pad((string) mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT),
                'account_holder_name' => "PT{$number} Demo",
            ]);
        }

        return $spec;
    }

    /** @return array<string, mixed> */
    protected function slot(int $weekday, int $timeIndex, array $module, array $classes, int $seed, float $hours, int $sem): array
    {
        return [
            'weekday' => $weekday,
            'time' => self::TIMES[$timeIndex][0].'-'.self::TIMES[$timeIndex][1],
            'module_code' => $module[0],
            'module_name' => $module[1],
            'class_code' => $classes[$seed % count($classes)],
            'room' => 'Room '.(100 + ($seed * 7) % 220),
            'students' => 25 + ($seed * 13) % 86,
            'hours' => $hours,
            'sem' => $sem,
        ];
    }

    // Planning

    /**
     * Every claim of every department that is not yet seeded: its stage
     * targets, rejections, timeline, sessions, hours and amount.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function planClaims(array $people): array
    {
        $claims = [];
        $index = 0;

        foreach ($people['departments'] as $dept) {
            if ($dept['seeded']) {
                $this->notes[] = "{$dept['department']->code} already has demo claims, skipped.";

                continue;
            }

            foreach ($dept['lecturers'] as $lecturer) {
                foreach ($this->claimShells($lecturer) as $shell) {
                    $claims[] = $shell + ['id' => $index++, 'dept_position' => $dept['position']];
                }
            }
        }

        $this->assignTargets($claims, $people);

        $plans = [];

        foreach ($claims as $claim) {
            $plan = $this->planClaim($claim, $this->lecturerOf($people, $claim));

            if ($plan !== null) {
                $plans[] = $plan;
            }
        }

        // Built in this order so a returned claim is never replaced by a later one.
        usort($plans, fn ($a, $b) => [$a['lecturer']['number'], $a['order']] <=> [$b['lecturer']['number'], $b['order']]);

        return $plans;
    }

    /** @return array<int, array<string, mixed>> */
    protected function claimShells(array $lecturer): array
    {
        $shells = [];

        foreach ($this->months as $i => $month) {
            $shells[] = [
                'email' => $lecturer['email'], 'department' => $lecturer['department'], 'kind' => 'monthly',
                'month' => $i, 'sem' => null, 'label' => $month['label'], 'start' => $month['start'], 'end' => $month['end'],
                'order' => $i, 'target' => null, 'reject' => null, 'reopen' => false,
            ];
        }

        foreach ($lecturer['sem_claims'] as $sem) {
            $shells[] = [
                'email' => $lecturer['email'], 'department' => $lecturer['department'], 'kind' => 'semester',
                'month' => null, 'sem' => $sem, 'label' => $this->semesters[$sem]['label'],
                'start' => $this->semesters[$sem]['start'], 'end' => $this->semesters[$sem]['end'],
                'order' => 100 + $sem, 'target' => null, 'reject' => null, 'reopen' => false,
            ];
        }

        return $shells;
    }

    protected function lecturerOf(array $people, array $claim): array
    {
        foreach ($people['departments'] as $dept) {
            foreach ($dept['lecturers'] as $lecturer) {
                if ($lecturer['email'] === $claim['email']) {
                    return $lecturer;
                }
            }
        }

        throw new \LogicException('Unknown lecturer '.$claim['email']);
    }

    /**
     * Decides which claims sit at which stage, which are rejected and which
     * were reopened. Everything not assigned here follows the natural timeline.
     */
    protected function assignTargets(array &$claims, array $people): void
    {
        $last = count($this->months) - 1;
        $profiles = [];

        foreach ($people['departments'] as $dept) {
            foreach ($dept['lecturers'] as $lecturer) {
                $profiles[$lecturer['email']] = $lecturer['profile'];
            }
        }

        $find = fn (string $email, string $kind, ?int $month) => collect($claims)->search(
            fn ($c) => $c['email'] === $email && $c['kind'] === $kind && $c['month'] === $month
        );

        // Newest claims at every stage: each department's October claims.
        $newest = ['finance_new', 'dean_new', 'hod_new'];

        foreach ($people['departments'] as $dept) {
            if ($dept['seeded']) {
                continue;
            }

            foreach ($dept['lecturers'] as $j => $lecturer) {
                $key = $find($lecturer['email'], 'monthly', $last);

                if ($key !== false) {
                    $claims[$key]['target'] = $newest[($j + $dept['position']) % 3];
                }
            }
        }

        // One October claim already paid on the last day, so payments reach early November.
        $third = $people['departments'][2] ?? null;
        $key = $third && ! $third['seeded'] ? $find($third['lecturers'][0]['email'], 'monthly', $last) : false;

        if ($key !== false) {
            $claims[$key]['target'] = 'paid_new';
            $claims[$key]['early'] = true;
        }

        // Claims waiting more than 7 days, in the first departments.
        $priority = ['medium', 'heavy', 'light'];

        foreach ($people['departments'] as $dept) {
            if ($dept['seeded']) {
                continue;
            }

            $ordered = collect($dept['lecturers'])->sortBy(fn ($l) => array_search($l['profile'], $priority))->values();

            foreach (self::STUCK[$dept['position']] ?? [] as $n => $target) {
                $lecturer = $ordered->get($n);
                $key = $lecturer ? $find($lecturer['email'], 'monthly', max(0, $last - 1)) : false;

                if ($key !== false && $claims[$key]['target'] === null) {
                    $claims[$key]['target'] = $target;
                }
            }
        }

        $total = count($claims);
        $quota = $total === 0 ? 0 : max(1, (int) round($total * 0.10));

        // Two rejected claims that were corrected and paid, from the first month.
        $reopened = 0;
        $stages = ['hod', 'dean'];

        foreach (['heavy', 'medium'] as $wanted) {
            foreach ($people['departments'] as $dept) {
                if ($reopened >= min(2, $quota) || $dept['seeded']) {
                    continue;
                }

                $lecturer = collect($dept['lecturers'])->firstWhere('profile', $wanted);
                $key = $lecturer ? $find($lecturer['email'], 'monthly', 0) : false;

                if ($key !== false && $claims[$key]['target'] === null && $claims[$key]['reject'] === null) {
                    $claims[$key]['reject'] = $stages[$reopened % 2];
                    $claims[$key]['reopen'] = true;
                    $reopened++;
                }
            }
        }

        // The rest stay rejected. Only claims no later claim of the same
        // lecturer overlaps are used, so the app never archives them.
        $candidates = [];

        foreach ([max(0, $last - 1), 0] as $month) {
            foreach ($people['departments'] as $dept) {
                $light = collect($dept['lecturers'])->firstWhere('profile', 'light');
                $key = $light && ! $dept['seeded'] ? $find($light['email'], 'monthly', $month) : false;

                if ($key !== false && $claims[$key]['target'] === null && $claims[$key]['reject'] === null) {
                    $candidates[] = $key;
                }
            }
        }

        // A long Dean wait (7 to 9 days) on two August claims, the stage's outliers.
        foreach ([1, 3] as $position) {
            $dept = $people['departments'][$position] ?? null;
            $lecturer = $dept && ! $dept['seeded'] ? collect($dept['lecturers'])->firstWhere('profile', 'medium') : null;
            $key = $lecturer ? $find($lecturer['email'], 'monthly', 0) : false;

            if ($key !== false && $claims[$key]['target'] === null && $claims[$key]['reject'] === null) {
                $claims[$key]['dean_days'] = true;
            }
        }

        $sequence = ['hod', 'hod', 'dean', 'hod', 'finance', 'hod'];

        foreach (array_slice($candidates, 0, max(0, $quota - $reopened)) as $n => $key) {
            $claims[$key]['reject'] = $sequence[$n % count($sequence)];
        }
    }

    /**
     * One claim, completely planned, or null (and a reported skip) when a rule
     * of the app means it cannot be built.
     *
     * @return array<string, mixed>|null
     */
    protected function planClaim(array $claim, array $lecturer): ?array
    {
        $name = "{$lecturer['name']} {$claim['label']}";

        if ($lecturer['user'] && (! $lecturer['user']->qualification || ! $lecturer['user']->hasBankDetails())) {
            $this->skipped[] = "{$name}: the existing user has no qualification or bank details.";

            return null;
        }

        $window = $this->submitWindow($claim);

        if ($window[0]->gt($window[1])) {
            $this->skipped[] = "{$name}: it cannot be submitted yet (the window opens after today).";

            return null;
        }

        $natural = ['reject' => null, 'reopen' => false, 'any_day' => $claim['kind'] === 'semester'];
        $target = ($claim['target'] ? self::TARGETS[$claim['target']] : []) + ['reject' => $claim['reject'], 'reopen' => $claim['reopen'], 'dean_days' => $claim['dean_days'] ?? false] + $natural;
        $chain = $this->solveChain($window, $target);

        if ($chain === null && ($claim['target'] !== null || $claim['reject'] !== null)) {
            $this->notes[] = "{$name}: the planned stage could not be fitted, it follows the natural timeline instead.";
            $chain = $this->solveChain($window, $natural);
        }

        if ($chain === null) {
            $this->skipped[] = "{$name}: no valid submission date within the deadline.";

            return null;
        }

        $submitDay = $chain['submit_day'];
        $rows = $claim['kind'] === 'semester'
            ? $this->semesterRows($lecturer, $claim['sem'], $submitDay)
            : $this->monthlyRows($lecturer, $claim, $submitDay);

        if ($rows['teaching_hours'] + $rows['duty_hours'] + $rows['odel_hours'] + $rows['marking_hours'] <= 0) {
            $this->skipped[] = "{$name}: nothing to claim in the period.";

            return null;
        }

        $paidDate = $chain['last_submit_at'];
        $rate = HourlyRate::resolveFor($lecturer['qualification'], $paidDate->copy()->utc());

        if (! $rate) {
            $this->skipped[] = "{$name}: no hourly rate applies to {$lecturer['qualification']->value} on {$paidDate->toDateString()}.";

            return null;
        }

        $hours = $rows['teaching_hours'] + $rows['duty_hours'] + $rows['odel_hours'] + $rows['marking_hours'];

        return $claim + [
            'lecturer' => $lecturer,
            'events' => $chain['events'],
            'status' => $chain['status'],
            'submit_day' => $submitDay,
            'created_at' => $this->stamp($submitDay->copy()->subDay()),
            'sessions' => $rows['sessions'],
            'teaching_hours' => $rows['teaching_hours'],
            'hours' => $hours,
            'rate' => (string) $rate->rate_per_hour,
            'amount' => round($hours * (float) $rate->rate_per_hour, 2),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} the first and last day the claim may be submitted */
    protected function submitWindow(array $claim): array
    {
        $end = collect($this->semesters)->max(fn ($s) => $s['end']->getTimestamp());
        $semesterEnd = Carbon::createFromTimestamp($end, self::TZ)->startOfDay();

        if ($claim['kind'] === 'semester') {
            return [$claim['end']->copy()->addDay(), $this->anchor->copy()];
        }

        if ($claim['month'] === count($this->months) - 1) {
            // Submitted in the last week of the month; a claim to be paid by today goes in a few days earlier.
            $from = $semesterEnd->copy()->subDays(empty($claim['early']) ? 4 : 9);

            return [$from->lt($claim['start']) ? $claim['start']->copy() : $from, $this->anchor->copy()];
        }

        // By the deadline day of the following month.
        $next = $claim['end']->copy()->addDay()->startOfDay();
        $deadline = $next->copy()->addDays($this->deadlineDay - 1);

        return [$next, $deadline->lt($this->anchor) ? $deadline : $this->anchor->copy()];
    }

    /**
     * A timeline for one claim: submission, then each stage's decision, with
     * the stage durations of the story. Retries until every date fits.
     *
     * @return array{events: array<int, array<string, mixed>>, status: string, submit_day: Carbon, last_submit_at: Carbon}|null
     */
    protected function solveChain(array $window, array $target): ?array
    {
        $days = [];

        for ($d = $window[0]->copy(); $d->lte($window[1]); $d->addDay()) {
            $days[] = $d->copy();
        }

        if ($days === []) {
            return null;
        }

        $weekdays = array_values(array_filter($days, fn ($d) => ! $d->isWeekend()));
        $pool = ($weekdays !== [] && empty($target['any_day'])) ? $weekdays : $days;

        for ($attempt = 0; $attempt < 900; $attempt++) {
            $chain = $this->tryChain($this->pick($pool), $target, $attempt < 650, $window);

            if ($chain !== null) {
                return $chain;
            }
        }

        return null;
    }

    protected function tryChain(Carbon $day, array $target, bool $strict, array $window): ?array
    {
        $submitAt = $this->stamp($day);

        if ($submitAt->gt($this->cutoff)) {
            return null;
        }

        $this->forcedDean = ! empty($target['dean_days']) ? mt_rand(7, 9) : null;
        $events = [['type' => 'submit', 'at' => $submitAt]];
        $reject = $target['reject'] ?? null;
        $state = $target['state'] ?? null;
        $explicit = $state !== null || $reject !== null;
        $limit = match ($state) {
            'hod' => 0,
            'dean' => 1,
            'finance' => 2,
            'paid' => 3,
            default => 3,
        };

        $run = $this->runStages($events, $day, $limit, $reject, $explicit, $strict);

        if ($run === null) {
            return null;
        }

        [$events, $approved, $rejected, $cursor] = $run;
        $lastSubmit = $submitAt;

        if ($reject !== null && ! $rejected) {
            return null;
        }

        if ($rejected && ! empty($target['reopen'])) {
            $resubmitDay = $cursor->copy()->startOfDay()->addDays(mt_rand(1, 3));

            if (($strict && $resubmitDay->isWeekend()) || $resubmitDay->gt($window[1])) {
                return null;
            }

            $lastSubmit = $this->stamp($resubmitDay);

            if ($lastSubmit->gt($this->cutoff)) {
                return null;
            }

            $events[] = ['type' => 'submit', 'at' => $lastSubmit];
            $run = $this->runStages($events, $resubmitDay, 3, null, true, $strict);

            if ($run === null) {
                return null;
            }

            [$events, $approved, $rejected] = $run;
        }

        if ($rejected && empty($target['reopen'])) {
            $status = 'rejected';
        } else {
            $status = ['submitted', 'hod_approved', 'dean_approved', 'paid'][$approved];
        }

        if (isset($target['age'])) {
            $age = $this->daysBetween(end($events)['at'], $this->anchor);

            if ($age < $target['age'][0] || $age > $target['age'][1]) {
                return null;
            }
        }

        return ['events' => $events, 'status' => $status, 'submit_day' => $day, 'last_submit_at' => $lastSubmit];
    }

    /**
     * Runs the approval stages from a submission day.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: bool, 3: Carbon}|null
     */
    protected function runStages(array $events, Carbon $from, int $limit, ?string $reject, bool $explicit, bool $strict): ?array
    {
        $approved = 0;
        $rejected = false;
        $cursor = $from->copy();

        foreach (['hod', 'dean', 'finance'] as $index => $stage) {
            if ($reject !== $stage && $index >= $limit) {
                break;
            }

            $cursor = $cursor->copy()->addDays($this->stageDays($stage));

            if ($strict && $cursor->isWeekend()) {
                return null;
            }

            $at = $this->stamp($cursor);

            if ($at->gt($this->cutoff)) {
                if ($explicit) {
                    return null;
                }

                break;
            }

            if ($reject === $stage) {
                $events[] = ['type' => 'reject', 'stage' => $stage, 'at' => $at, 'comment' => $this->pick(self::REJECTIONS[$stage])];
                $rejected = true;

                break;
            }

            $events[] = ['type' => 'approve', 'stage' => $stage, 'at' => $at, 'comment' => $this->pick(self::APPROVAL_NOTES[$stage])];
            $approved++;
        }

        return [$events, $approved, $rejected, $cursor];
    }

    /** Days a claim waits at a stage: Dean slowest (with rare long waits), then Finance, then HOD. */
    protected function stageDays(string $stage): int
    {
        return match ($stage) {
            'hod' => $this->weighted([1 => 35, 2 => 40, 3 => 25]),
            'dean' => $this->forcedDean ?? (mt_rand(1, 100) <= 12 ? mt_rand(6, 9) : $this->weighted([3 => 25, 4 => 45, 5 => 30])),
            default => $this->weighted([2 => 25, 3 => 30, 4 => 25, 5 => 12, 6 => 8]),
        };
    }

    // Sessions

    /** @return array<string, mixed> */
    protected function monthlyRows(array $lecturer, array $claim, Carbon $submitDay): array
    {
        $rows = [];
        $teaching = 0.0;
        $month = $claim['month'];
        $last = count($this->months) - 1;
        $upTo = $claim['end']->lt($submitDay) ? $claim['end']->copy() : $submitDay->copy();

        foreach ($lecturer['slots'] as $slot) {
            $sem = $this->semesters[$slot['sem']];
            $from = $claim['start']->gt($sem['start']) ? $claim['start'] : $sem['start'];
            $to = $upTo->lt($sem['end']) ? $upTo : $sem['end'];

            foreach ($this->weeklyDates($slot['weekday'], $from, $to) as $date) {
                $rows[] = $this->teachingRow($slot, $sem, $date);
                $teaching += $slot['hours'];
            }
        }

        $duty = 0.0;
        $odel = 0.0;
        $scripts = 0;
        $profile = $lecturer['profile'];

        // Marking: a little at the end of September, a lot in October.
        $scriptRange = match (true) {
            $month === $last => ['heavy' => [90, 150], 'medium' => [60, 110], 'light' => [30, 60]][$profile],
            $month === $last - 1 => ['heavy' => [40, 70], 'medium' => [20, 40], 'light' => [0, 0]][$profile],
            default => [0, 0],
        };
        $scripts = $scriptRange[1] > 0 ? mt_rand($scriptRange[0], $scriptRange[1]) : 0;

        if ($scripts > 0) {
            $parts = $scripts >= 80 ? [intdiv($scripts * 6, 10), $scripts - intdiv($scripts * 6, 10)] : [$scripts];
            $notes = $month === $last
                ? ['End of semester examination scripts', 'Continuous assessment scripts']
                : ['Continuous assessment scripts', 'Test scripts'];

            foreach ($parts as $n => $part) {
                $rows[] = [
                    'source' => 'manual', 'activity_type' => 'marking', 'is_odel' => false, 'hours' => 0,
                    'script_count' => $part, 'description' => $notes[$n % count($notes)].' for '.$lecturer['slots'][$n % count($lecturer['slots'])]['module_code'],
                    'confirmed' => true,
                ];
            }
        }

        // Invigilation: the October examination period only.
        if ($month === $last) {
            $semesterEnd = collect($this->semesters)->max(fn ($s) => $s['end']->getTimestamp());
            $examEnd = Carbon::createFromTimestamp($semesterEnd, self::TZ)->startOfDay();
            $examFrom = $examEnd->copy()->subDays(18);
            $dates = $this->datesBetween($examFrom->gt($claim['start']) ? $examFrom : $claim['start'], $upTo->lt($examEnd) ? $upTo : $examEnd, true);
            $dates = $this->shuffle($dates);
            $count = ['heavy' => 4, 'medium' => 3, 'light' => 2][$profile];
            $dates = array_slice($dates, 0, $count);
            usort($dates, fn ($a, $b) => $a->getTimestamp() <=> $b->getTimestamp());

            foreach ($dates as $n => $date) {
                $rows[] = [
                    'source' => 'manual', 'activity_type' => 'invigilation', 'invigilation_type' => $n === 2 ? 'deferred' : 'exam',
                    'is_odel' => false, 'session_date' => $date->toDateString(), 'hours' => 3, 'confirmed' => true,
                ];
                $duty += 3;
            }
        }

        // ODeL contact sessions, for lecturers flagged to teach ODeL.
        if ($lecturer['odel']) {
            $odelCount = match (true) {
                $month === $last => $profile === 'heavy' ? 4 : 3,
                $month === $last - 1 => 2,
                default => 0,
            };
            $saturdays = $odelCount > 0 ? $this->weeklyDates(6, $claim['start'], $upTo) : [];
            $saturdays = array_slice($this->shuffle($saturdays), 0, $odelCount);
            usort($saturdays, fn ($a, $b) => $a->getTimestamp() <=> $b->getTimestamp());

            foreach ($saturdays as $n => $date) {
                $slot = $lecturer['slots'][$n % count($lecturer['slots'])];
                $rows[] = [
                    'source' => 'manual', 'activity_type' => 'other', 'is_odel' => true, 'session_date' => $date->toDateString(),
                    'hours' => 2, 'module_code' => $slot['module_code'], 'module_name' => $slot['module_name'],
                    'class_code' => strtoupper($slot['class_code']).'O', 'description' => 'ODeL contact session', 'confirmed' => true,
                ];
                $odel += 2;
            }
        }

        return [
            'sessions' => $rows,
            'teaching_hours' => $teaching,
            'duty_hours' => $duty,
            'odel_hours' => $odel,
            'marking_hours' => (float) MarkingHours::forScripts((int) collect($rows)->sum('script_count'), $this->scriptsPerHour),
        ];
    }

    /** @return array<string, mixed> */
    protected function semesterRows(array $lecturer, int $sem, Carbon $submitDay): array
    {
        $semester = $this->semesters[$sem];
        $slot = $lecturer['sem_slots'][$sem];
        $to = $submitDay->lt($semester['end']) ? $submitDay : $semester['end'];
        $rows = [];
        $teaching = 0.0;

        foreach ($this->weeklyDates($slot['weekday'], $semester['start'], $to) as $date) {
            $rows[] = $this->teachingRow($slot, $semester, $date);
            $teaching += $slot['hours'];
        }

        return ['sessions' => $rows, 'teaching_hours' => $teaching, 'duty_hours' => 0.0, 'odel_hours' => 0.0, 'marking_hours' => 0.0];
    }

    /** @return array<string, mixed> */
    protected function teachingRow(array $slot, array $semester, Carbon $date): array
    {
        return [
            'source' => 'timetable', 'activity_type' => 'teaching', 'is_odel' => false,
            'session_date' => $date->toDateString(), 'day' => $date->englishDayOfWeek, 'time' => $slot['time'],
            'module_code' => $slot['module_code'], 'module_name' => $slot['module_name'], 'class_code' => $slot['class_code'],
            'room' => $slot['room'], 'semester_id' => $semester['id'], 'semester_name' => $semester['model']->name,
            'hours' => $slot['hours'], 'student_count' => $slot['students'], 'confirmed' => true,
        ];
    }

    /** Teaching days of one weekday, leaving out public holidays and other non-teaching periods. */
    protected function weeklyDates(int $weekday, Carbon $from, Carbon $to): array
    {
        $dates = [];
        $d = $from->copy()->startOfDay();
        $d->addDays((($weekday - $d->dayOfWeekIso) + 7) % 7);

        for (; $d->lte($to); $d->addDays(7)) {
            if ($this->nonTeaching->forDate($d) === null) {
                $dates[] = $d->copy();
            }
        }

        return $dates;
    }

    /** Weekdays (optionally) between two dates that are teaching days. */
    protected function datesBetween(Carbon $from, Carbon $to, bool $weekdaysOnly): array
    {
        $dates = [];

        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            if (($weekdaysOnly && $d->isWeekend()) || $this->nonTeaching->forDate($d) !== null) {
                continue;
            }

            $dates[] = $d->copy();
        }

        return $dates;
    }

    // Execution

    /**
     * Writes the users and claims. Each claim is built in its own transaction
     * through the app's services, with the clock set to when each step happened.
     *
     * @return array<int, array<string, mixed>> report rows, from the stored data
     */
    protected function writeDemo(array $people, array $plan): array
    {
        $original = Carbon::getTestNow();
        $users = [];
        $rows = [];

        try {
            $createdAt = $this->semesters[1]['start']->copy()->subDays(3)->setTime(9, 0);

            $approvers = ['dean' => $people['dean'], 'finance' => $people['finance']];
            $approvers['dean']['model'] = $this->ensureUser($people['dean'], $createdAt, $users);
            $approvers['finance']['model'] = $this->ensureUser($people['finance'], $createdAt, $users);
            $hods = [];

            foreach ($people['departments'] as $dept) {
                $hods[$dept['department']->code] = $this->ensureUser($dept['hod'], $createdAt, $users);
            }

            $lecturers = [];

            foreach ($people['departments'] as $dept) {
                foreach ($dept['lecturers'] as $lecturer) {
                    if ($lecturer['user']) {
                        $lecturers[$lecturer['email']] = $lecturer['user'];

                        continue;
                    }

                    $spec = $lecturer['create'];
                    $spec['attributes']['onboarded_by_id'] = $hods[$lecturer['department']]->id;
                    $spec['attributes']['invited_at'] = $createdAt->copy()->utc();
                    $spec['attributes']['invite_accepted_at'] = $createdAt->copy()->addDay()->utc();
                    $lecturers[$lecturer['email']] = $this->createUser($spec, $createdAt, $users);
                }
            }

            foreach ($plan as $claimPlan) {
                $row = $this->buildClaim($claimPlan, $lecturers[$claimPlan['lecturer']['email']], $hods[$claimPlan['department']], $approvers);

                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        } finally {
            Carbon::setTestNow($original);
        }

        $this->line('Created '.count($users).' users and '.count($rows).' claims.');

        return $rows;
    }

    protected function ensureUser(array $spec, Carbon $at, array &$created): User
    {
        return $spec['user'] ?? $this->createUser($spec['create'], $at, $created);
    }

    protected function createUser(array $spec, Carbon $at, array &$created): User
    {
        return $this->atTime($at, function () use ($spec, &$created) {
            $user = new User($spec['attributes']);
            $user->forceFill(['email_verified_at' => now()]);
            $user->save();

            app(AuditLog::class)->record('user.created', "Demo user created: {$user->name} ({$spec['role']->label()})", $user, [
                'role' => $spec['role']->value,
                'demo' => true,
            ]);

            $created[] = $user->id;

            return $user;
        });
    }

    /** @return array<string, mixed>|null */
    protected function buildClaim(array $plan, User $lecturer, User $hod, array $approvers): ?array
    {
        $name = "{$lecturer->name} {$plan['label']}";
        $decisions = app(ClaimDecisionService::class);
        $submission = app(ClaimSubmissionService::class);
        $actors = ['hod' => $hod, 'dean' => $approvers['dean']['model'], 'finance' => $approvers['finance']['model']];

        try {
            $claim = DB::transaction(function () use ($plan, $lecturer, $decisions, $submission, $actors) {
                $claim = $this->atTime($plan['created_at'], function () use ($plan, $lecturer) {
                    $claim = Claim::create([
                        'lecturer_id' => $lecturer->id,
                        'period_type' => $plan['kind'],
                        'period_start' => $plan['start']->toDateString(),
                        'period_end' => $plan['end']->toDateString(),
                        'period_label' => $plan['label'],
                        'status' => 'draft',
                    ]);

                    foreach ($plan['sessions'] as $row) {
                        $claim->sessions()->create($row);
                    }

                    return $claim;
                });

                foreach ($plan['events'] as $event) {
                    $this->atTime($event['at'], function () use ($event, &$claim, $lecturer, $decisions, $submission, $actors) {
                        if ($event['type'] === 'submit') {
                            $claim = $submission->submit($claim->fresh(), $lecturer);

                            return;
                        }

                        $stage = ApprovalStage::from($event['stage']);

                        $claim = $event['type'] === 'approve'
                            ? $decisions->approve($claim->fresh(), $actors[$event['stage']], $stage, $event['comment'], $stage === ApprovalStage::Finance ? $this->paymentReference($event['at']) : null)
                            : $decisions->reject($claim->fresh(), $actors[$event['stage']], $stage, $event['comment']);
                    });
                }

                return $claim->fresh();
            });
        } catch (Throwable $e) {
            $this->skipped[] = "{$name}: {$e->getMessage()}";

            return null;
        }

        return $this->rowFromClaim($claim->load('approvals'), $plan);
    }

    protected function paymentReference(Carbon $at): string
    {
        $prefix = 'PV-'.$at->copy()->setTimezone(self::TZ)->format('Ymd').'-';
        $this->paymentCounters[$prefix] ??= ClaimApproval::query()->where('payment_reference', 'like', $prefix.'%')->count();

        do {
            $reference = $prefix.str_pad((string) ++$this->paymentCounters[$prefix], 3, '0', STR_PAD_LEFT);
        } while (ClaimApproval::query()->where('payment_reference', $reference)->exists());

        return $reference;
    }

    // Reporting

    /** @return array<int, array<string, mixed>> */
    protected function planRows(array $plan): array
    {
        return array_map(fn ($p) => [
            'department' => $p['department'],
            'label' => $p['label'],
            'kind' => $p['kind'],
            'status' => $p['status'],
            'hours' => $p['hours'],
            'teaching_hours' => $p['teaching_hours'],
            'amount' => $p['amount'],
            'sems' => $this->semsOf($p['sessions']),
            'paid_at' => $p['status'] === 'paid' ? collect($p['events'])->last()['at'] : null,
            'events' => $p['events'],
        ], $plan);
    }

    /** @return array<string, mixed> */
    protected function rowFromClaim(Claim $claim, array $plan): array
    {
        $submittedAt = $claim->submitted_at->copy()->setTimezone(self::TZ);
        $events = [['type' => 'submit', 'at' => $submittedAt]];

        foreach ($claim->approvals->whereNotNull('decision')->sortBy('decided_at') as $approval) {
            if ($approval->decided_at->gte($claim->submitted_at)) {
                $events[] = [
                    'type' => $approval->decision->value === 'approved' ? 'approve' : 'reject',
                    'stage' => $approval->stage->value,
                    'at' => $approval->decided_at->copy()->setTimezone(self::TZ),
                ];
            }
        }

        return [
            'department' => $plan['department'],
            'label' => $plan['label'],
            'kind' => $plan['kind'],
            'status' => $claim->status->value,
            'hours' => (float) $claim->total_hours,
            'teaching_hours' => $plan['teaching_hours'],
            'amount' => (float) $claim->total_amount,
            'sems' => $this->semsOf($plan['sessions']),
            'paid_at' => $claim->paid_at?->copy()->setTimezone(self::TZ),
            'events' => $events,
            'ever_rejected' => $claim->approvals->contains(fn ($a) => $a->decision?->value === 'rejected'),
        ];
    }

    /** @return array<int, int> the semesters (1 and 2) a claim's timetable sessions belong to */
    protected function semsOf(array $sessions): array
    {
        $ids = collect($sessions)->where('source', 'timetable')->pluck('semester_id')->unique();

        return collect($this->semesters)->filter(fn ($s) => $ids->contains($s['id']))->keys()->all();
    }

    protected function printUsers(array $people): void
    {
        $this->newLine();
        $this->line('Users');
        $rows = [];

        foreach ($people['creates'] as $create) {
            $rows[] = [$create['role']->label(), $create['name'], $create['email'], 'create'];
        }

        $reused = [['Dean', $people['dean']], ['Finance', $people['finance']]];

        foreach ($people['departments'] as $dept) {
            $reused[] = ["HOD {$dept['department']->code}", $dept['hod']];
        }

        foreach ($reused as [$role, $spec]) {
            if ($spec['user']) {
                $rows[] = [$role, $spec['name'], $spec['user']->email, 'reuse'];
            }
        }

        $this->table(['Role', 'Name', 'Email', 'Action'], $rows);
        $this->line('Demo users sign in with the password "'.self::PASSWORD.'".');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function printSummary(array $rows, array $plan): void
    {
        $this->newLine();

        if ($rows === []) {
            $this->line('No claims to create.');
        } else {
            $this->printClaims($rows);
        }

        foreach ($this->notes as $note) {
            $this->line("Note: {$note}");
        }

        $this->newLine();
        $this->line('Claims skipped: '.count($this->skipped));

        foreach ($this->skipped as $skip) {
            $this->line(" - {$skip}");
        }
    }

    protected function printClaims(array $rows): void
    {
        $statuses = ['submitted', 'hod_approved', 'dean_approved', 'paid', 'rejected'];
        $byDept = collect($rows)->groupBy(fn ($r) => $r['department']);
        $table = [];

        foreach ($byDept->sortKeys() as $code => $group) {
            $line = [$code, $group->count()];

            foreach ($statuses as $status) {
                $line[] = $group->where('status', $status)->count();
            }

            $line[] = $this->money($group->where('status', '!=', 'rejected')->sum('amount'));
            $line[] = $this->money($group->where('status', 'paid')->sum('amount'));

            foreach ([1, 2] as $sem) {
                $inSem = $group->filter(fn ($r) => in_array($sem, $r['sems'], true));
                $line[] = $inSem->count().' / '.$inSem->where('status', 'paid')->count();
            }

            $table[] = $line;
        }

        $this->line('Claims per department and status');
        $this->table(['Dept', 'Claims', 'Submitted', 'HOD ok', 'Dean ok', 'Paid', 'Rejected', 'Claimed MWK', 'Paid MWK', 'Sem 1 (all/paid)', 'Sem 2 (all/paid)'], $table);

        $monthly = [];

        foreach (collect($rows)->groupBy('label') as $label => $group) {
            $monthly[] = [$label, $group->count(), round($group->sum('hours'), 2), $this->money($group->where('status', '!=', 'rejected')->sum('amount'))];
        }

        $this->line('Totals by claim period');
        $this->table(['Period', 'Claims', 'Hours', 'Claimed MWK'], $monthly);

        $paid = collect($rows)->where('status', 'paid')->filter(fn ($r) => $r['paid_at'])
            ->groupBy(fn ($r) => $r['paid_at']->format('Y-m'))->sortKeys();
        $this->line('Paid by month');
        $this->table(['Month', 'Claims', 'Paid MWK'], $paid->map(fn ($g, $month) => [$month, $g->count(), $this->money($g->sum('amount'))])->values()->all());

        $days = ['hod' => [], 'dean' => [], 'finance' => []];

        foreach ($rows as $r) {
            $events = $r['events'];
            $submitIndex = collect($events)->keys()->filter(fn ($i) => $events[$i]['type'] === 'submit')->last();
            $previous = $events[$submitIndex]['at'];

            foreach (array_slice($events, $submitIndex + 1) as $event) {
                if ($event['type'] === 'approve') {
                    $days[$event['stage']][] = $this->daysBetween($previous, $event['at']);
                    $previous = $event['at'];
                }
            }
        }

        $this->line('Average days at each stage');
        $this->table(['Stage', 'Decisions', 'Average days', 'Longest'], collect($days)->map(fn ($d, $stage) => [
            ucfirst($stage), count($d), $d === [] ? '-' : round(array_sum($d) / count($d), 1), $d === [] ? '-' : max($d),
        ])->values()->all());

        $total = count($rows);
        $ever = collect($rows)->filter(fn ($r) => $r['ever_rejected'] ?? collect($r['events'])->contains('type', 'reject'))->count();
        $now = collect($rows)->where('status', 'rejected')->count();
        $this->line(sprintf('Rejected at some point: %d of %d claims (%.1f%%); still rejected: %d; rejected then paid: %d.', $ever, $total, $total ? $ever / $total * 100 : 0, $now, $ever - $now));

        $waiting = [];

        foreach (['submitted' => 'HOD', 'hod_approved' => 'Dean', 'dean_approved' => 'Finance'] as $status => $stage) {
            $ages = collect($rows)->where('status', $status)->map(fn ($r) => $this->daysBetween(end($r['events'])['at'], $this->anchor));
            $waiting[] = [$stage, $ages->count(), $ages->isEmpty() ? '-' : $ages->min(), $ages->isEmpty() ? '-' : $ages->max(), $ages->filter(fn ($a) => $a > 7)->count()];
        }

        $this->line('Claims waiting (age in days since they reached the stage)');
        $this->table(['Stage', 'Waiting', 'Newest', 'Oldest', 'Over 7 days'], $waiting);

        $bands = ['0-7' => [0, 7], '8-14' => [8, 14], '15+' => [15, 9999]];
        $finance = collect($rows)->where('status', 'dean_approved')->map(fn ($r) => $this->daysBetween(end($r['events'])['at'], $this->anchor));
        $this->line('Finance backlog: '.collect($bands)->map(fn ($b, $label) => "{$label} days: ".$finance->filter(fn ($a) => $a >= $b[0] && $a <= $b[1])->count())->implode(', '));
    }

    protected function money(float|int $amount): string
    {
        return number_format($amount, 0);
    }

    // Removal

    protected function remove(bool $dry): int
    {
        $demo = User::query()->where('email', 'like', '%'.self::DEMO_DOMAIN)->get();

        if ($demo->isEmpty()) {
            $this->line('No demo users found, nothing to remove.');

            return self::SUCCESS;
        }

        $lecturerIds = $demo->where('role', UserRole::Lecturer)->modelKeys();
        $claimIds = Claim::query()->whereIn('lecturer_id', $lecturerIds)->pluck('id')->all();
        $others = $demo->reject(fn (User $u) => $u->role === UserRole::Lecturer);

        // Approvers made by this command are kept if they decided any claim that is not being removed.
        $keep = $others->filter(fn (User $u) => ClaimApproval::query()->where('approver_id', $u->id)->whereNotIn('claim_id', $claimIds)->exists()
            || User::query()->where('onboarded_by_id', $u->id)->whereNotIn('id', $lecturerIds)->exists());
        $delete = $demo->reject(fn (User $u) => $keep->contains('id', $u->id));

        $this->line(sprintf('%s %d claims, %d users (%d lecturers).', $dry ? 'Would remove' : 'Removing', count($claimIds), $delete->count(), count($lecturerIds)));

        foreach ($keep as $user) {
            $this->line("Keeping {$user->email}: it has decided claims that are not demo claims.");
        }

        if ($dry) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($claimIds, $delete, $lecturerIds) {
            if ($claimIds !== []) {
                foreach (array_chunk($claimIds, 500) as $chunk) {
                    DB::table('claim_views')->whereIn('claim_id', $chunk)->delete();
                    DB::table('claim_approvals')->whereIn('claim_id', $chunk)->delete();
                    DB::table('claim_sessions')->whereIn('claim_id', $chunk)->delete();
                    DB::table('claims')->whereIn('id', $chunk)->delete();
                }
            }

            $userIds = $delete->modelKeys();

            AuditEntry::query()->where(function ($q) use ($claimIds, $userIds) {
                $q->where(fn ($w) => $w->where('subject_type', Claim::class)->whereIn('subject_id', $claimIds))
                    ->orWhere(fn ($w) => $w->where('subject_type', User::class)->whereIn('subject_id', $userIds));
            })->delete();

            // Lecturers first: they point at the HODs who onboarded them.
            User::query()->whereIn('id', array_intersect($userIds, $lecturerIds))->delete();
            User::query()->whereIn('id', array_diff($userIds, $lecturerIds))->delete();
        });

        $this->line('Done.');

        return self::SUCCESS;
    }

    // Helpers

    /** Runs $callback with the clock set to $at, whatever the real time is. */
    protected function atTime(Carbon $at, callable $callback): mixed
    {
        Carbon::setTestNow($at->copy()->utc());

        return $callback();
    }

    protected function day(Carbon $date): Carbon
    {
        return Carbon::parse($date->toDateString(), self::TZ)->startOfDay();
    }

    /** A working-hours time on a day (08:00 to 16:59 in Blantyre). */
    protected function stamp(Carbon $day): Carbon
    {
        return $day->copy()->startOfDay()->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59));
    }

    protected function daysBetween(Carbon $from, Carbon $to): int
    {
        $a = $from->copy()->setTimezone(self::TZ)->startOfDay();
        $b = $to->copy()->setTimezone(self::TZ)->startOfDay();

        return (int) round(($b->getTimestamp() - $a->getTimestamp()) / 86400);
    }

    protected function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    protected function weighted(array $weights): int
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return (int) $value;
            }
        }

        return (int) array_key_last($weights);
    }

    protected function shuffle(array $items): array
    {
        $items = array_values($items);

        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
