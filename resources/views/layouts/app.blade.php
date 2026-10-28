<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' - '.config('app.name') : config('app.name') }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#eef2fb] text-gray-700 antialiased min-h-screen flex flex-col md:flex-row">

    @php
        $user = auth()->user();
        $initials = collect(preg_split('/\s+/', trim($user->name)))
            ->filter()
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->take(2)
            ->implode('');
    @endphp

    <header class="md:hidden w-full bg-[#1c1669] text-white px-4 py-3 flex items-center justify-between shadow-sm z-40 sticky top-0">
        <div class="flex items-center gap-2.5">
            <img src="https://accommodation.mubas.ac.mw/images/logo-white.png" alt="MUBAS" class="h-7 w-auto object-contain">
            <span class="text-sm font-semibold">{{ $title ?? 'Payment Claims' }}</span>
        </div>
        <button type="button" data-drawer-open class="min-w-11 min-h-11 flex items-center justify-center cursor-pointer" aria-label="Open navigation menu" aria-controls="sidebarMenu" aria-expanded="false">
            <span class="material-symbols-outlined text-2xl block">menu</span>
        </button>
    </header>

    <aside id="sidebarMenu" role="dialog" aria-modal="true" aria-label="Navigation" class="fixed inset-y-0 left-0 transform -translate-x-full md:translate-x-0 md:sticky md:top-0 transition-transform duration-300 z-50 w-64 xl:w-72 bg-[#1c1669] text-white flex flex-col p-5 md:[@media(max-height:760px)]:py-3 shrink-0 h-screen">
        <div class="flex justify-end md:hidden shrink-0">
            <button type="button" data-drawer-close class="min-w-11 min-h-11 flex items-center justify-center text-white/70 hover:text-white cursor-pointer" aria-label="Close navigation menu">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div class="shrink-0 flex flex-col items-center mb-7 border-b border-white/10 pb-6 [@media(max-height:760px)]:mb-3 [@media(max-height:760px)]:pb-3">
            <img src="https://accommodation.mubas.ac.mw/images/logo-white.png" alt="MUBAS Crest" class="h-20 [@media(max-height:760px)]:h-14 w-auto object-contain mb-3 [@media(max-height:760px)]:mb-1.5">
            <p class="text-[11px] uppercase tracking-widest text-center font-semibold text-blue-100">Payment Claims</p>
            <p class="text-[11px] text-blue-200/70 mt-0.5">{{ $user->role->label() }}</p>
        </div>

        <nav class="flex-1 min-h-0 overflow-y-auto flex flex-col">
            <div class="my-auto space-y-1 md:space-y-2 md:[@media(max-height:760px)]:space-y-0.5 [@media(max-height:760px)]:space-y-0.5">
                @include('layouts.partials.nav')
            </div>
        </nav>

        <div class="shrink-0 border-t border-white/10 pt-5 flex flex-col items-center text-center mt-6 [@media(max-height:760px)]:pt-3 [@media(max-height:760px)]:mt-3">
            <div class="w-10 h-10 [@media(max-height:760px)]:w-8 [@media(max-height:760px)]:h-8 bg-white/10 rounded-full flex items-center justify-center text-sm [@media(max-height:760px)]:text-xs font-semibold mb-2 [@media(max-height:760px)]:mb-1">{{ $initials }}</div>
            <h4 class="text-sm font-semibold truncate max-w-full [@media(max-height:760px)]:leading-tight">{{ $user->name }}</h4>
            <p class="text-[11px] text-blue-200/70 mb-4 [@media(max-height:760px)]:mb-2 truncate max-w-full [@media(max-height:760px)]:leading-tight">{{ $user->email }}</p>
            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <button type="submit" class="w-full min-h-11 md:[@media(max-height:760px)]:min-h-8 bg-white/10 hover:bg-white/20 text-white text-sm md:[@media(max-height:760px)]:text-xs font-medium rounded-md transition text-center flex items-center justify-center cursor-pointer">Sign out</button>
            </form>
        </div>
    </aside>

    <main class="w-full p-4 sm:p-6 md:p-8 flex flex-col gap-5 overflow-y-auto">
        @isset($header)
            <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
                {{ $header }}
            </div>
        @endisset

        {{ $slot }}
    </main>

    <script>
        (function () {
            var sidebar = document.getElementById('sidebarMenu');
            if (!sidebar) return;

            var openButtons = document.querySelectorAll('[data-drawer-open]');
            var closeButtons = document.querySelectorAll('[data-drawer-close]');
            var lastFocused = null;

            function focusableEls() {
                return sidebar.querySelectorAll('a[href], button:not([disabled])');
            }

            function isOpen() {
                return window.getComputedStyle(sidebar).transform === 'none' && window.innerWidth < 768;
            }

            function openDrawer() {
                lastFocused = document.activeElement;
                sidebar.classList.remove('-translate-x-full');
                openButtons.forEach(function (btn) { btn.setAttribute('aria-expanded', 'true'); });
                var els = focusableEls();
                if (els.length) els[0].focus();
                document.addEventListener('keydown', onKeydown);
            }

            function closeDrawer() {
                sidebar.classList.add('-translate-x-full');
                openButtons.forEach(function (btn) { btn.setAttribute('aria-expanded', 'false'); });
                document.removeEventListener('keydown', onKeydown);
                if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
            }

            function onKeydown(e) {
                if (e.key === 'Escape') {
                    closeDrawer();
                    return;
                }

                if (e.key !== 'Tab') return;

                var els = Array.prototype.slice.call(focusableEls());
                if (!els.length) return;

                var first = els[0];
                var last = els[els.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }

            openButtons.forEach(function (btn) { btn.addEventListener('click', openDrawer); });
            closeButtons.forEach(function (btn) { btn.addEventListener('click', closeDrawer); });
        })();
    </script>

</body>
</html>
