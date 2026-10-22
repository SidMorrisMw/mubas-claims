@php
    $field = 'w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition';
    $statusLabel = $service->statusLabel($user);
    $waiting = $service->isWaitingToAccept($user);
@endphp

<x-app-layout title="{{ $user->name }}">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs text-gray-500">{{ $user->role->label() }}</p>
            <h1 class="text-xl font-bold text-gray-900 mt-0.5 break-words">{{ $user->name }}</h1>
            <p class="text-sm text-gray-600 mt-1 break-all">{{ $user->email }}</p>
            <span class="inline-block bg-gray-100 text-gray-700 text-xs font-semibold px-2.5 py-1 rounded-full mt-2">{{ $statusLabel }}</span>
        </div>
        <a href="{{ route('admin.users.index') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition shrink-0">Back to users</a>
    </div>

    @if (session('success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">{{ session('success') }}</div>
    @endif

    @if (session('warning'))
        <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">{{ session('warning') }}</div>
    @endif

    @if ($errors->has('user'))
        <div class="bg-red-50 border border-red-100 text-red-800 text-sm rounded-xl px-4 py-3">{{ $errors->first('user') }}</div>
    @endif

    @if ($isSelf)
        <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
            <p class="text-sm text-gray-600">This is your own account. You cannot change or deactivate it here.</p>
        </div>
    @else
        <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
            <h2 class="text-sm font-semibold text-gray-900">Role and unit</h2>
            <p class="text-sm text-gray-500 mt-0.5">A Head of Department and a lecturer need a department. A Dean needs a school.</p>

            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                @csrf
                @method('PATCH')
                <div>
                    <label for="role" class="text-sm text-gray-700 block mb-1.5">Role</label>
                    <select id="role" name="role" class="{{ $field }}">
                        @foreach (\App\Enums\UserRole::cases() as $option)
                            <option value="{{ $option->value }}" @selected(old('role', $user->role->value) === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('role')" class="mt-1" />
                </div>
                <div>
                    <label for="department_code" class="text-sm text-gray-700 block mb-1.5">Department</label>
                    <select id="department_code" name="department_code" class="{{ $field }}">
                        <option value="">Not needed</option>
                        @foreach ($departments as $code => $name)
                            <option value="{{ $code }}" @selected(old('department_code', $user->department_code) === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="school_code" class="text-sm text-gray-700 block mb-1.5">School</label>
                    <select id="school_code" name="school_code" class="{{ $field }}">
                        <option value="">Not needed</option>
                        @foreach ($schools as $code => $name)
                            <option value="{{ $code }}" @selected(old('school_code', $user->school_code) === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($user->isLecturer())
                    <div>
                        <label for="qualification" class="text-sm text-gray-700 block mb-1.5">Qualification</label>
                        <select id="qualification" name="qualification" class="{{ $field }}">
                            @unless ($user->qualification)
                                <option value="">Not set</option>
                            @endunless
                            @foreach (\App\Enums\Qualification::cases() as $option)
                                <option value="{{ $option->value }}" @selected(old('qualification', $user->qualification?->value) === $option->value)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('qualification')" class="mt-1" />
                    </div>
                    <div>
                        <label for="timetable_username" class="text-sm text-gray-700 block mb-1.5">Timetable username</label>
                        <input type="text" id="timetable_username" name="timetable_username" value="{{ old('timetable_username', $user->timetable_username) }}" class="{{ $field }}" placeholder="Not linked">
                        <x-input-error :messages="$errors->get('timetable_username')" class="mt-1" />
                    </div>
                    <div class="flex items-end">
                        <input type="hidden" name="teaches_odel" value="0">
                        <label class="flex items-center gap-2.5 min-h-11 cursor-pointer">
                            <input type="checkbox" name="teaches_odel" value="1" @checked(old('teaches_odel', $user->teaches_odel)) class="w-4 h-4 accent-[#1c1669] rounded shrink-0">
                            <span class="text-sm text-gray-600">Teaches ODeL sessions</span>
                        </label>
                    </div>
                @endif
                <div class="sm:col-span-3">
                    <button type="submit" class="w-full sm:w-auto min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Save role and unit</button>
                </div>
            </form>
        </section>

        <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6 space-y-5">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Access</h2>
                @if ($user->isActive())
                    <p class="text-sm text-gray-500 mt-0.5">Deactivating signs them out on their next request and blocks sign-in until you reactivate them.</p>
                    <form method="POST" action="{{ route('admin.users.deactivate', $user) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="w-full sm:w-auto min-h-11 bg-white border border-red-200 hover:bg-red-50 text-red-700 text-sm font-semibold px-5 rounded-md transition cursor-pointer">Deactivate account</button>
                    </form>
                @else
                    <p class="text-sm text-gray-500 mt-0.5">This account cannot sign in.</p>
                    <form method="POST" action="{{ route('admin.users.reactivate', $user) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="w-full sm:w-auto min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Reactivate account</button>
                    </form>
                @endif
            </div>

            @if ($waiting && $user->isActive())
                <div class="pt-5 border-t border-gray-100">
                    <h2 class="text-sm font-semibold text-gray-900">Invite</h2>
                    <p class="text-sm text-gray-500 mt-0.5">Not accepted yet. A new invite replaces the previous link.</p>
                    <form method="POST" action="{{ route('admin.users.resendInvite', $user) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="w-full sm:w-auto min-h-11 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold px-5 rounded-md transition cursor-pointer">Resend invite</button>
                    </form>
                </div>
            @endif
        </section>
    @endif

</x-app-layout>
