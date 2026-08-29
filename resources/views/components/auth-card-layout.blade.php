@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}{{ $title ? ' - '.$title : '' }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#eef2fb] min-h-screen flex items-center justify-center p-4 sm:p-6 antialiased">

    <div class="bg-white w-full max-w-[440px] rounded-xl shadow-lg border border-gray-100 p-7 sm:p-9">

        <div class="flex flex-col items-center text-center shrink-0">
            <img
                src="{{ asset('images/MUBAS new logo.png') }}"
                alt="MUBAS Crest Logo"
                class="h-20 w-auto object-contain mb-3"
            >
            <p class="text-base font-extrabold text-gray-900 mt-1">Payment Claims System</p>
            @isset($heading)
                <p class="text-sm text-gray-500 mt-2">{{ $heading }}</p>
            @endisset
        </div>

        <div class="mt-7">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="mt-6 text-center">
                {{ $footer }}
            </div>
        @endisset

    </div>

</body>
</html>
