@php
    $statusBadge = fn ($lecturer) => match ($lecturer->inviteStatus()?->value) {
        'accepted' => ['label' => 'Accepted', 'class' => 'bg-green-50 text-green-700'],
        'expired' => ['label' => 'Expired', 'class' => 'bg-amber-50 text-amber-700'],
        'pending' => ['label' => 'Pending', 'class' => 'bg-blue-50 text-blue-700'],
        default => ['label' => 'Unknown', 'class' => 'bg-gray-100 text-gray-700'],
    };
@endphp

<x-app-layout title="Part-time lecturers">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? 'None' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Part-time lecturers</h1>
        <p class="text-sm text-gray-500 mt-1">Everyone you've given access to this system.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('hod.lecturers') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Search</a>
        <a href="{{ route('hod.lecturers.onboarded') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">Onboarded</a>
    </div>

    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Onboarded lecturers</h2>
            <span class="text-xs text-gray-500 shrink-0">{{ $lecturers->count() }} lecturer{{ $lecturers->count() === 1 ? '' : 's' }}</span>
        </div>

        @if ($lecturers->isEmpty())
            <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                <span class="material-symbols-outlined text-4xl text-[#1c1669]">group_add</span>
                <p class="text-sm text-gray-600 max-w-sm">You haven't onboarded any part-time lecturers yet. Search your department's timetable to get started.</p>
                <a href="{{ route('hod.lecturers') }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition mt-1">Search lecturers</a>
            </div>
        @else
            {{-- Below sm: stacked cards --}}
            <div class="sm:hidden divide-y divide-gray-100">
                @foreach ($lecturers as $lecturer)
                    @php $badge = $statusBadge($lecturer); @endphp
                    <div class="p-4 space-y-1.5">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-900 break-words">{{ $lecturer->name }}</p>
                            <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full shrink-0">{{ $badge['label'] }}</span>
                        </div>
                        <p class="text-xs text-gray-500 break-words">{{ $lecturer->email }}</p>
                        <p class="text-xs text-gray-500">{{ $lecturer->qualification?->label() ?? 'Qualification not set' }}</p>
                        <p class="text-xs text-gray-500">
                            {{ $lecturer->timetable_username ? 'Linked · '.$lecturer->timetable_username : 'Not linked to a timetable record' }}
                        </p>
                        <p class="text-xs text-gray-500">
                            Onboarded {{ $lecturer->created_at->format('d M Y') }} &middot; {{ $lecturer->claims_count }} claim{{ $lecturer->claims_count === 1 ? '' : 's' }}
                        </p>
                    </div>
                @endforeach
            </div>

            {{-- sm and up: table --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                        <tr>
                            <th class="px-5 sm:px-6 py-3 font-medium">Name</th>
                            <th class="px-4 py-3 font-medium">Qualification</th>
                            <th class="px-4 py-3 font-medium">Invite</th>
                            <th class="px-4 py-3 font-medium">Onboarded</th>
                            <th class="px-4 py-3 font-medium">Timetable</th>
                            <th class="px-5 sm:px-6 py-3 font-medium text-right">Claims</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($lecturers as $lecturer)
                            @php $badge = $statusBadge($lecturer); @endphp
                            <tr>
                                <td class="px-5 sm:px-6 py-3.5 whitespace-nowrap">
                                    <p class="font-medium text-gray-900">{{ $lecturer->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $lecturer->email }}</p>
                                </td>
                                <td class="px-4 py-3.5 text-gray-600 whitespace-nowrap">{{ $lecturer->qualification?->label() ?? '-' }}</td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full">{{ $badge['label'] }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-gray-500 whitespace-nowrap">{{ $lecturer->created_at->format('d M Y') }}</td>
                                <td class="px-4 py-3.5 text-gray-600 whitespace-nowrap">
                                    {{ $lecturer->timetable_username ?? 'Not linked' }}
                                </td>
                                <td class="px-5 sm:px-6 py-3.5 text-right text-gray-900 whitespace-nowrap">{{ $lecturer->claims_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

</x-app-layout>
