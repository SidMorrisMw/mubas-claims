@props(['approval'])

@php
    $approver = $approval->approver;
    $decisionVerb = $approval->decision?->value === 'rejected' ? 'Rejected' : 'Approved';

    $roleContext = null;
    if ($approver) {
        $roleContext = $approver->role->label();

        if ($approval->stage->value === 'hod' && $approver->department_code) {
            $department = \App\Models\Department::where('code', $approver->department_code)->first();
            $roleContext .= $department ? ", {$department->name}" : '';
        } elseif ($approval->stage->value === 'dean' && $approver->school_code) {
            $school = \App\Models\School::where('code', $approver->school_code)->first();
            $roleContext .= $school ? ", {$school->name}" : '';
        }
    }
@endphp

<div {{ $attributes->merge(['class' => 'border border-gray-100 rounded-lg p-4 bg-[#f7f9fd]']) }}>
    @if ($approver?->signature_path)
        <img
            src="{{ \Illuminate\Support\Facades\Storage::disk('local')->url($approver->signature_path) }}"
            alt="{{ $approver->name }}'s signature"
            class="h-14 max-w-[12rem] object-contain object-left mb-2"
        >
    @endif
    <p class="text-sm font-semibold text-gray-900">{{ $decisionVerb }} by {{ $approver?->name ?? 'Unknown' }}</p>
    @if ($roleContext)
        <p class="text-sm text-gray-600">{{ $roleContext }}</p>
    @endif
    <p class="text-xs text-gray-500 mt-1">{{ $approval->decided_at?->format('d F Y \a\t g:i A') }}</p>
    <p class="text-xs text-gray-500">Claim {{ $approval->claim->reference }}</p>
    @if ($approval->comment)
        <p class="text-sm text-gray-700 mt-2 italic break-words">&ldquo;{{ $approval->comment }}&rdquo;</p>
    @endif
</div>
