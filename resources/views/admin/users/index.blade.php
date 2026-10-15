@php
    $field = 'w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition';
    $roleOptions = ['all' => 'All roles'] + collect(\App\Enums\UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all();
    $badge = fn (string $s) => match ($s) {
        'Inactive' => 'bg-gray-100 text-gray-700',
        'Invited' => 'bg-blue-50 text-blue-700',
        default => 'bg-green-50 text-green-700',
    };
@endphp

<x-app-layout title="Users">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Users</h1>
        <p class="text-sm text-gray-500 mt-1">Everyone with access to the system. Invite Heads of Department, Deans, Finance and administrators, and change roles or deactivate accounts here.</p>
    </div>

    @if (session('success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">{{ session('success') }}</div>
    @endif

    @if ($errors->has('user'))
        <div class="bg-red-50 border border-red-100 text-red-800 text-sm rounded-xl px-4 py-3">{{ $errors->first('user') }}</div>
    @endif

    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <h2 class="text-sm font-semibold text-gray-900">Add staff user</h2>
        <p class="text-sm text-gray-500 mt-0.5">They get an email with a link to set their own password. The link works for 7 days.</p>

        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
            @csrf
            <div>
                <label for="new-name" class="text-sm text-gray-700 block mb-1.5">Full name</label>
                <input type="text" id="new-name" name="name" value="{{ old('name') }}" required maxlength="255" class="{{ $field }}">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>
            <div>
                <label for="new-email" class="text-sm text-gray-700 block mb-1.5">Email</label>
                <input type="email" id="new-email" name="email" value="{{ old('email') }}" required maxlength="255" class="{{ $field }}">
                <x-input-error :messages="$errors->get('email')" class="mt-1" />
            </div>
            <div>
                <label for="new-role" class="text-sm text-gray-700 block mb-1.5">Role</label>
                <select id="new-role" name="role" required class="{{ $field }}">
                    @foreach (\App\Services\UserAdministration::STAFF_ROLES as $staffRole)
                        <option value="{{ $staffRole->value }}" @selected(old('role') === $staffRole->value)>{{ $staffRole->label() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('role')" class="mt-1" />
            </div>
            <div>
                <label for="new-department" class="text-sm text-gray-700 block mb-1.5">Department (Head of Department)</label>
                <select id="new-department" name="department_code" class="{{ $field }}">
                    <option value="">Not needed</option>
                    @foreach ($departments as $code => $name)
                        <option value="{{ $code }}" @selected(old('department_code') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="new-school" class="text-sm text-gray-700 block mb-1.5">School (Dean)</label>
                <select id="new-school" name="school_code" class="{{ $field }}">
                    <option value="">Not needed</option>
                    @foreach ($schools as $code => $name)
                        <option value="{{ $code }}" @selected(old('school_code') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:self-end">
                <button type="submit" class="w-full sm:w-auto min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Send invite</button>
            </div>
        </form>
    </section>

    <form method="GET" action="{{ route('admin.users.index') }}" class="bg-white rounded-xl border border-gray-100 p-4 sm:p-5 flex flex-col sm:flex-row gap-3 sm:items-end">
        <div class="flex-1 min-w-0">
            <label for="user-search" class="text-sm text-gray-700 block mb-1.5">Search</label>
            <input type="search" id="user-search" name="q" value="{{ $q }}" maxlength="100" placeholder="Name or email" class="{{ $field }}">
        </div>
        <div class="sm:w-48">
            <label for="user-role" class="text-sm text-gray-700 block mb-1.5">Role</label>
            <select id="user-role" name="role" class="{{ $field }}">
                @foreach ($roleOptions as $value => $label)
                    <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:w-40">
            <label for="user-status" class="text-sm text-gray-700 block mb-1.5">Status</label>
            <select id="user-status" name="status" class="{{ $field }}">
                @foreach (\App\Services\UserAdministration::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Search</button>
            @if ($q !== '' || $role !== 'all' || $status !== 'all')
                <a href="{{ route('admin.users.index') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Clear</a>
            @endif
        </div>
    </form>

    <section class="bg-white rounded-xl border border-gray-100">
        @if ($users->isEmpty())
            <div class="p-6 sm:p-8 text-center">
                <p class="text-sm text-gray-600">No users match{{ $q !== '' ? ' "'.$q.'"' : ' these filters' }}.</p>
            </div>
        @else
            <div class="sm:hidden divide-y divide-gray-100">
                @foreach ($users as $row)
                    @php $statusLabel = $service->statusLabel($row); @endphp
                    <div class="p-4 space-y-1.5">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-900 break-words min-w-0">{{ $row->name }}</p>
                            <span class="{{ $badge($statusLabel) }} text-xs font-semibold px-2.5 py-1 rounded-full shrink-0">{{ $statusLabel }}</span>
                        </div>
                        <p class="text-sm text-gray-600 break-all">{{ $row->email }}</p>
                        <p class="text-sm text-gray-600">{{ $row->role->label() }}{{ ($units['departments'][$row->department_code] ?? $units['schools'][$row->school_code] ?? null) ? ', '.($units['departments'][$row->department_code] ?? $units['schools'][$row->school_code]) : '' }}</p>
                        <a href="{{ route('admin.users.edit', $row) }}" class="min-h-11 inline-flex items-center text-sm font-medium text-[#148bc2]">Manage</a>
                    </div>
                @endforeach
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                            <th class="px-5 py-3 font-medium">Name</th>
                            <th class="px-3 py-3 font-medium">Email</th>
                            <th class="px-3 py-3 font-medium">Role</th>
                            <th class="px-3 py-3 font-medium">Department or school</th>
                            <th class="px-3 py-3 font-medium">Status</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($users as $row)
                            @php $statusLabel = $service->statusLabel($row); @endphp
                            <tr>
                                <td class="px-5 py-3 font-medium text-gray-900">{{ $row->name }}</td>
                                <td class="px-3 py-3 text-gray-600 break-all">{{ $row->email }}</td>
                                <td class="px-3 py-3 text-gray-600">{{ $row->role->label() }}</td>
                                <td class="px-3 py-3 text-gray-600">{{ $units['departments'][$row->department_code] ?? $units['schools'][$row->school_code] ?? '-' }}</td>
                                <td class="px-3 py-3"><span class="{{ $badge($statusLabel) }} text-xs font-semibold px-2.5 py-1 rounded-full">{{ $statusLabel }}</span></td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('admin.users.edit', $row) }}" class="text-sm font-medium text-[#148bc2]">Manage</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @include('partials.pager', ['paginator' => $users])
        @endif
    </section>

</x-app-layout>
