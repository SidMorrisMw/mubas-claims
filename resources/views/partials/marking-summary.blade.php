{{--
    Marking paid from scripts, as one block. Expects: $markingDuties (rows),
    $markingScripts, $markingHours, $scriptsPerHour, and optionally
    $showEvidence for the reviewer pages.
--}}
@if ($markingDuties->isNotEmpty())
    @php $hoursWord = (int) $markingHours === 1 ? 'hour' : 'hours'; @endphp
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-900">Marking</h3>
        </div>
        <div class="px-5 sm:px-6 py-3">
            <p class="text-sm font-medium text-gray-900">Marking: {{ $markingScripts }} scripts at {{ $scriptsPerHour }} per hour = {{ (int) $markingHours }} {{ $hoursWord }}</p>

            @if ($markingDuties->count() > 1 || filled($markingDuties->first()->description) || (($showEvidence ?? false) && filled($markingDuties->first()->evidence_path)))
                <ul class="mt-2 space-y-1">
                    @foreach ($markingDuties as $marking)
                        <li class="text-sm text-gray-600 break-words">
                            {{ ($marking->script_count ?? 0).' scripts'.(filled($marking->description) ? ': '.$marking->description : '') }}
                            @if (($showEvidence ?? false) && $marking->evidence_path)
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('local')->url($marking->evidence_path) }}" target="_blank" rel="noopener" class="text-xs text-[#148bc2] font-semibold underline">{{ $marking->evidence_filename ?? 'View evidence' }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endif
