@props(['sessions'])

{{-- Timetable sessions claimed on a non-teaching day. Uses only the period
     name and reason stored on each session at the time it was claimed, so a
     period changed or removed later never alters what this shows. The hours
     are already inside the claim total, not added on top. --}}
@if ($sessions->isNotEmpty())
    <div class="bg-amber-50 border border-amber-100 rounded-xl px-5 py-4 space-y-3">
        <div>
            <p class="text-sm font-semibold text-amber-900">
                {{ $sessions->count() }} session{{ $sessions->count() === 1 ? '' : 's' }} claimed on non-teaching days
            </p>
            <p class="text-xs text-amber-800 mt-0.5">These hours are already included in the total.</p>
        </div>
        <div class="divide-y divide-amber-100">
            @foreach ($sessions as $session)
                <div class="py-2 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-amber-900 min-w-0 break-words">
                            {{ $session->session_date?->format('D, d M Y') }}
                            <span class="text-amber-600">&middot;</span>
                            {{ $session->class_code ?? 'Class not set' }}
                        </p>
                        <p class="text-amber-900 font-medium shrink-0 whitespace-nowrap">{{ $session->hours }} hrs</p>
                    </div>
                    <p class="text-xs text-amber-800 mt-0.5 break-words">{{ $session->override_period_name }}</p>
                    <p class="text-xs text-amber-800 italic mt-0.5 break-words">&ldquo;{{ $session->override_reason }}&rdquo;</p>
                </div>
            @endforeach
        </div>
    </div>
@endif
