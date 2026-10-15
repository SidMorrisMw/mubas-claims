{{--
    The reviewer's one-line check of what a claim is made of. Expects $data
    (ClaimReviewData) and $hoursFmt. A claim from before marking was paid by
    scripts keeps its original two-part wording.
--}}
@php $strong = fn ($text) => '<strong class="text-gray-900">'.e($text).'</strong>'; @endphp
<p class="text-sm text-gray-700">
    @if ($data->scheduledHours !== null)
        Timetable shows <strong class="text-gray-900">{{ $hoursFmt($data->scheduledHours) }} hours</strong> scheduled in this period.
    @endif
    @if ($data->scriptsPerHour !== null)
        @php
            $parts = [$strong($hoursFmt($data->teachingHours).' teaching hours')];

            if ($data->markingScripts > 0) {
                $parts[] = $strong($hoursFmt($data->markingHours).' marking hours').' ('.e($data->markingScripts).' scripts at '.e($data->scriptsPerHour).' per hour)';
            }

            if ($data->invigilationHours > 0) {
                $parts[] = $strong($hoursFmt($data->invigilationHours).' invigilation hours');
            }

            $otherDutyHours = $data->dutyHours - $data->invigilationHours;
            if ($otherDutyHours > 0) {
                $parts[] = $strong($hoursFmt($otherDutyHours).' other duty hours');
            }

            if ($data->odelSessions->isNotEmpty()) {
                $parts[] = $strong($hoursFmt($data->odelHours).' ODeL hours');
            }
        @endphp
        This claim has {!! implode(', ', $parts) !!}.
    @elseif ($data->odelSessions->isNotEmpty())
        This claim has <strong class="text-gray-900">{{ $hoursFmt($data->teachingHours) }} teaching hours</strong>,
        <strong class="text-gray-900">{{ $hoursFmt($data->dutyHours) }} duty hours</strong>
        and <strong class="text-gray-900">{{ $hoursFmt($data->odelHours) }} ODeL hours</strong>.
    @else
        This claim has <strong class="text-gray-900">{{ $hoursFmt($data->teachingHours) }} teaching hours</strong>
        and <strong class="text-gray-900">{{ $hoursFmt($data->dutyHours) }} duty hours</strong>.
    @endif
</p>
