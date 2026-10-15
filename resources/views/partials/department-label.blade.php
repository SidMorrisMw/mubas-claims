{{-- A department as its code with the full name on hover, or the name alone when there is no code. Expects $code and $name. --}}
@if (filled($code ?? null) && $code !== ($name ?? null))<span title="{{ $name }}">{{ $code }}</span>@else{{ $name ?? $code }}@endif
