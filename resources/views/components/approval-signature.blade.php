@props(['approval'])

@php
    $approver = $approval->approver;

    // Finance doesn't "approve" — they record that payment already
    // happened elsewhere. Same decision value in the database (there's no
    // third ApprovalDecision case), different word on screen because it's
    // a different act.
    $decisionVerb = match (true) {
        $approval->decision?->value === 'rejected' => 'Rejected',
        $approval->stage->value === 'finance' => 'Marked as paid',
        default => 'Approved',
    };

    // The DB field being set isn't enough on its own — a missing or
    // deleted file must fall back to the text-only block, not a broken
    // <img>. Gate::check(), not authorize(): a viewer with no permission
    // (or the file simply missing) both just mean "don't show the image."
    $signatureVisible = $approver?->signature_path
        && \Illuminate\Support\Facades\Storage::disk('local')->exists($approver->signature_path)
        && \Illuminate\Support\Facades\Gate::check('viewSignature', $approver);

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

    // Visible to whoever reviews claims (HOD, Dean, Finance), not the
    // lecturer and not admin, who has no role in approval.
    $viewer = auth()->user();
    $reviewerViewing = $viewer && ($viewer->isHod() || $viewer->isDean() || $viewer->isFinance());
    $referenceVisible = $approval->reference && $reviewerViewing;
    $paymentReferenceVisible = $approval->payment_reference && $reviewerViewing;
@endphp

<div {{ $attributes->merge(['class' => 'border border-gray-100 rounded-lg p-4 bg-[#f7f9fd]']) }}>
    @if ($signatureVisible)
        <img
            src="{{ route('signatures.show', $approver) }}"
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
    @if ($referenceVisible)
        <p class="text-xs text-gray-500">Approval ref {{ $approval->reference }}</p>
    @endif
    @if ($paymentReferenceVisible)
        <p class="text-xs text-gray-500">Payment ref {{ $approval->payment_reference }}</p>
    @endif
    @if ($approval->comment)
        <p class="text-sm text-gray-700 mt-2 italic break-words">&ldquo;{{ $approval->comment }}&rdquo;</p>
    @endif
</div>
