@php
    $inviteStatus = $lecturer->inviteStatus();
    $statusBadge = match ($inviteStatus?->value) {
        'accepted' => ['label' => 'Accepted', 'class' => 'bg-green-50 text-green-700'],
        'expired' => ['label' => 'Expired', 'class' => 'bg-amber-50 text-amber-700'],
        'pending' => ['label' => 'Pending', 'class' => 'bg-blue-50 text-blue-700'],
        default => ['label' => 'Unknown', 'class' => 'bg-gray-100 text-gray-700'],
    };
@endphp

<x-app-layout title="{{ $lecturer->name }}">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">Part-time lecturer</p>
            <h1 class="text-xl font-bold text-gray-900 mt-0.5">{{ $lecturer->name }}</h1>
            <span class="inline-block {{ $statusBadge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full mt-1.5">{{ $statusBadge['label'] }} invite</span>
        </div>
        <a href="{{ route('hod.lecturers') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition shrink-0">Back to search</a>
    </div>

    @if (session('lecturer_onboarded'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            {{ $lecturer->name }} has been onboarded and their invite is on its way to {{ $lecturer->email }}.
        </div>
    @endif

    @if ($errors->has('account'))
        <div class="bg-red-50 border border-red-100 text-red-800 text-sm rounded-xl px-4 py-3">{{ $errors->first('account') }}</div>
    @endif

    @if (! $lecturer->isActive())
        <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">This account is inactive. It cannot sign in or be sent an invite until the administrator reactivates it.</div>
    @endif

    @if (session('invite_resent'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            A new invite has been sent to {{ $lecturer->email }}. The previous link no longer works.
        </div>
    @endif

    @if (session('teaches_odel_updated'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            ODeL setting updated for {{ $lecturer->name }}.
        </div>
    @endif

    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <dl class="space-y-4 text-sm max-w-md">
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">Email</dt>
                <dd class="text-gray-900 text-right break-words">{{ $lecturer->email }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">Qualification</dt>
                <dd class="text-gray-900 text-right">{{ $lecturer->qualification?->label() ?? 'Not set' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">Timetable record</dt>
                <dd class="text-gray-900 text-right break-all">{{ $lecturer->timetable_username ?? 'Not linked yet' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">Onboarded</dt>
                <dd class="text-gray-900 text-right">
                    {{ $lecturer->created_at->format('d M Y') }}
                    @if ($lecturer->onboardedBy)
                        by {{ $lecturer->onboardedBy->name }}
                    @endif
                </dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">Invite</dt>
                <dd class="text-gray-900 text-right">
                    @if ($inviteStatus?->value === 'accepted')
                        Accepted {{ $lecturer->invite_accepted_at->format('d M Y') }}
                    @else
                        {{ $statusBadge['label'] }} &middot; sent {{ $lecturer->invited_at?->format('d M Y') }}
                    @endif
                </dd>
            </div>
        </dl>

        @if ($inviteStatus?->value !== 'accepted')
            <form method="POST" action="{{ route('hod.lecturers.resendInvite', $lecturer) }}" class="pt-5 mt-5 border-t border-gray-100">
                @csrf
                <button type="submit" class="min-h-11 inline-flex items-center px-5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Resend invite</button>
                <p class="text-xs text-gray-500 mt-2">Sending a new invite makes the previous link stop working, even if it hadn't expired.</p>
            </form>
        @endif

        <form method="POST" action="{{ route('hod.lecturers.teachesOdel.update', $lecturer) }}" class="pt-5 mt-5 border-t border-gray-100">
            @csrf
            @method('PATCH')
            <label class="flex items-start gap-2.5 cursor-pointer">
                <input type="checkbox" name="teaches_odel" value="1" @checked($lecturer->teaches_odel) class="mt-0.5 w-4 h-4 accent-[#1c1669] rounded shrink-0">
                <span class="text-sm text-gray-600">Teaches ODeL sessions</span>
            </label>
            <p class="text-xs text-gray-500 mt-1 ml-[1.625rem]">Lets {{ $lecturer->name }} manually enter ODeL contact sessions on their claims.</p>
            <button type="submit" class="mt-3 min-h-11 inline-flex items-center px-5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Save</button>
        </form>
    </section>

</x-app-layout>
