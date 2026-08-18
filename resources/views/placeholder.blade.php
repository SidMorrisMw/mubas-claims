<x-app-layout :title="$title">
    <x-slot name="header">
        <h1 class="text-xl font-bold text-gray-900">{{ $title }}</h1>
        <p class="text-sm text-gray-500 mt-1">{{ $description }}</p>
    </x-slot>

    <div class="bg-white rounded-xl border border-gray-100 p-10 flex flex-col items-center text-center gap-2">
        <span class="material-symbols-outlined text-4xl text-[#1c1669]">construction</span>
        <h2 class="text-base font-semibold text-gray-900">Coming soon</h2>
        <p class="text-sm text-gray-500 max-w-sm">This page is not built yet.</p>
    </div>
</x-app-layout>
