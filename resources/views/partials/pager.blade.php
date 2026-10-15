{{-- Previous and next for a paginator, keeping the query string it was built with. --}}
@if ($paginator->hasPages())
    <div class="px-5 sm:px-6 py-3 border-t border-gray-100 flex items-center justify-between gap-3">
        @if ($paginator->onFirstPage())
            <span class="min-h-11 inline-flex items-center text-sm text-gray-400">Previous</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="min-h-11 inline-flex items-center text-sm font-medium text-[#148bc2]">Previous</a>
        @endif

        <span class="text-xs text-gray-500">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="min-h-11 inline-flex items-center text-sm font-medium text-[#148bc2]">Next</a>
        @else
            <span class="min-h-11 inline-flex items-center text-sm text-gray-400">Next</span>
        @endif
    </div>
@endif
