<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStaffUserRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Models\Claim;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\UserAdministration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UsersController extends Controller
{
    public function __construct(protected UserAdministration $users) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'role', 'status']);
        $status = array_key_exists($filters['status'] ?? '', UserAdministration::STATUSES) ? $filters['status'] : 'all';

        return view('admin.users.index', [
            'users' => $this->users->page($filters),
            'units' => $this->users->unitNames(),
            'q' => Claim::searchTerm($filters['q'] ?? null),
            'role' => UserRole::tryFrom((string) ($filters['role'] ?? ''))?->value ?? 'all',
            'status' => $status,
            'service' => $this->users,
            'departments' => Department::orderBy('name')->pluck('name', 'code'),
            'schools' => School::orderBy('name')->pluck('name', 'code'),
        ]);
    }

    public function store(StoreStaffUserRequest $request): RedirectResponse
    {
        $user = $this->users->invite($request->user(), $request->validated());

        return redirect()->route('admin.users.index')->with('success', "Invite sent to {$user->email}.");
    }

    public function edit(Request $request, User $user): View
    {
        return view('admin.users.edit', [
            'user' => $user,
            'service' => $this->users,
            'isSelf' => $request->user()->is($user),
            'departments' => Department::orderBy('name')->pluck('name', 'code'),
            'schools' => School::orderBy('name')->pluck('name', 'code'),
        ]);
    }

    public function update(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        $this->users->changeRoleAndUnit(
            $request->user(), $user, $request->enum('role', UserRole::class),
            $request->validated('department_code'), $request->validated('school_code'),
        );

        $this->users->changeLecturerDetails(
            $request->user(), $user->refresh(), $request->enum('qualification', Qualification::class),
            // A field the form did not send is left as it is, never cleared.
            $request->has('timetable_username') ? $request->validated('timetable_username') : $user->timetable_username,
            $request->has('teaches_odel') ? $request->boolean('teaches_odel') : (bool) $user->teaches_odel,
        );

        return redirect()->route('admin.users.edit', $user)->with('success', 'Saved.');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $result = $this->users->deactivate($request->user(), $user);

        return redirect()->route('admin.users.edit', $user)
            ->with('success', "{$user->name} is now inactive.")
            ->with('warning', $result['warning']);
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        $this->users->reactivate($request->user(), $user);

        return redirect()->route('admin.users.edit', $user)->with('success', "{$user->name} is active again.");
    }

    public function resendInvite(User $user): RedirectResponse
    {
        $this->users->resendInvite($user);

        return redirect()->route('admin.users.edit', $user)->with('success', "A new invite has been sent to {$user->email}.");
    }
}
