@php
    $markerClasses = fn ($state) => match ($state->value) {
        'completed' => 'bg-green-600 text-white',
        'current' => 'bg-amber-500 text-white',
        'rejected' => 'bg-amber-700 text-white',
        default => 'bg-white border-2 border-gray-200 text-gray-400',
    };
@endphp

<section class="bg-white rounded-xl border border-gray-100">
    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
        <h2 class="text-sm font-semibold text-gray-900">Where your claim is</h2>
    </div>

    <div class="p-5 sm:p-6">
        <ol class="relative border-l border-gray-200 ml-2 pl-6 space-y-7 text-sm">
            @foreach ($timeline->stages as $stage)
                <li class="relative">
                    <span class="absolute -left-[31px] top-0.5 rounded-full w-5 h-5 flex items-center justify-center shrink-0 {{ $markerClasses($stage->state) }}">
                        @if ($stage->state->value === 'completed')
                            <span class="material-symbols-outlined text-[13px]">check</span>
                        @elseif ($stage->state->value === 'rejected')
                            <span class="material-symbols-outlined text-[13px]">close</span>
                        @elseif ($stage->state->value === 'current')
                            <span class="w-2 h-2 bg-white rounded-full block animate-pulse"></span>
                        @endif
                    </span>

                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h3 class="font-semibold {{ $stage->state->value === 'upcoming' ? 'text-gray-400' : 'text-gray-900' }}">
                            {{ $stage->label }}
                        </h3>
                        @if ($stage->state->value === 'current')
                            <span class="bg-amber-50 text-amber-700 text-[11px] font-semibold px-2 py-0.5 rounded-full">In progress</span>
                        @elseif ($stage->state->value === 'rejected')
                            <span class="bg-amber-50 text-amber-700 text-[11px] font-semibold px-2 py-0.5 rounded-full">Returned</span>
                        @endif
                    </div>

                    @if ($stage->timestamp)
                        <p class="text-xs text-gray-500 mt-0.5">{{ $stage->timestamp->format('d M Y \a\t g:i A') }}</p>
                    @endif

                    @if ($stage->subtitle)
                        <p class="text-xs {{ $stage->state->value === 'upcoming' ? 'text-gray-400' : 'text-gray-500' }} mt-0.5">{{ $stage->subtitle }}</p>
                    @endif

                    @if ($stage->helperText)
                        <p class="text-xs mt-2 rounded-md p-3 leading-relaxed {{ $stage->state->value === 'rejected' ? 'bg-amber-50 text-amber-800' : 'bg-[#f7f9fd] text-gray-600' }}">
                            {{ $stage->helperText }}
                        </p>
                    @endif

                    @if ($stage->approval && in_array($stage->state->value, ['completed', 'rejected'], true))
                        <div class="mt-3 max-w-md">
                            <x-approval-signature :approval="$stage->approval" />
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</section>

@if ($timeline->previousAttempts->isNotEmpty())
    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <details class="group">
            <summary class="px-5 sm:px-6 py-4 min-h-11 flex items-center justify-between gap-3 cursor-pointer select-none">
                <span class="text-sm font-semibold text-gray-900">
                    <span class="group-open:hidden">Show earlier attempts ({{ $timeline->previousAttempts->count() }})</span>
                    <span class="hidden group-open:inline">Hide earlier attempts</span>
                </span>
                <span class="material-symbols-outlined text-gray-400 text-lg transition-transform group-open:rotate-180">expand_more</span>
            </summary>

            <div class="border-t border-gray-100 divide-y divide-gray-100">
                @foreach ($timeline->previousAttempts as $index => $attempt)
                    <div class="p-5 sm:p-6 space-y-3">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            Attempt {{ $index + 1 }}
                            @if ($attempt->submittedAt)
                                &middot; submitted {{ $attempt->submittedAt->format('d M Y') }}
                            @endif
                        </p>
                        <div class="space-y-3">
                            @foreach ($attempt->approvals as $approval)
                                <x-approval-signature :approval="$approval" class="border border-gray-100 rounded-lg p-4 bg-[#f7f9fd] max-w-md" />
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    </section>
@endif
