<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} - Sign In</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#eef2fb] min-h-screen flex items-center justify-center p-4 sm:p-6 md:p-8 antialiased">

    <div class="bg-white w-full max-w-[440px] md:max-w-[980px] rounded-xl shadow-lg overflow-hidden flex flex-col md:flex-row border border-gray-100">

        <!-- Left: form panel -->
        <div class="w-full md:w-[44%] p-7 sm:p-9 lg:p-8 flex flex-col justify-between">

            <div class="flex flex-col items-center text-center shrink-0">
                <img
                    src="{{ asset('images/MUBAS new logo.png') }}"
                    alt="MUBAS Crest Logo"
                    class="h-20 md:h-24 w-auto object-contain mb-3 md:mb-4"
                >
                <p class="text-base font-extrabold text-gray-900 mt-1">Payment Claims System</p>
            </div>

            <x-auth-session-status class="mt-4 text-sm text-green-600 text-center" :status="session('status')" />

            <form method="POST" action="{{ route('login') }}" class="space-y-4 mt-7">
                @csrf

                <div class="space-y-1.5">
                    <label for="email" class="text-sm text-gray-700 block">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="{{ old('email') }}"
                        placeholder="staffid-lastname@mubas.ac.mw"
                        class="w-full bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                        required
                        autofocus
                        autocomplete="username"
                    >
                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                </div>

                <div class="space-y-1.5">
                    <label for="password" class="text-sm text-gray-700 block">Password</label>
                    <div class="relative">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter Password"
                            class="w-full bg-[#eef1f8] border border-transparent text-gray-800 rounded-md px-3.5 py-2.5 pr-10 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition-all"
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" id="togglePassword" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 flex items-center cursor-pointer">
                            <span class="material-symbols-outlined text-xl">visibility</span>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('password')" class="mt-1" />
                </div>

                <div class="block">
                    <label for="remember_me" class="inline-flex items-center gap-2 cursor-pointer">
                        <input id="remember_me" type="checkbox" class="w-4 h-4 accent-[#1c1669] rounded" name="remember">
                        <span class="text-sm text-gray-600">Remember me</span>
                    </label>
                </div>

                <button
                    type="submit"
                    class="w-full bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-3 px-4 rounded-md shadow-sm transition-colors active:scale-[0.99] mt-1 cursor-pointer"
                >
                    Sign in
                </button>

                @if (Route::has('password.request'))
                    <div class="pt-1">
                        <a href="{{ route('password.request') }}" class="text-sm text-[#148bc2] hover:underline font-medium">Forgot Password?</a>
                    </div>
                @endif
            </form>

            <a
                href="#"
                class="flex items-center justify-between gap-3 bg-[#eef2fb] border border-[#d7e3f9] rounded-md px-4 py-3 mt-6 text-[#148bc2] text-sm font-medium hover:bg-[#e4ecfa] transition-colors"
            >
                <span>Read Login Instructions Here</span>
                <span class="material-symbols-outlined text-lg">open_in_new</span>
            </a>
        </div>

        <!-- Right: image panel -->
        <div class="hidden md:block flex-1 relative">
            <img
               src="{{ asset('images/lecturers-mubas.png') }}"
                alt="MUBAS Campus"
                class="absolute inset-0 w-full h-full object-cover object-center"
            >
            <div class="absolute inset-0 flex items-center justify-center p-6">
                <div class="bg-[#1c1669] text-white font-bold uppercase tracking-widest text-xs lg:text-sm px-6 lg:px-8 py-4 rounded shadow-lg flex items-center gap-2.5 lg:gap-3 whitespace-nowrap">
                    <span>Submit</span>
                    <span class="w-1.5 h-1.5 rounded-full bg-yellow-400 block"></span>
                    <span>Track</span>
                    <span class="w-1.5 h-1.5 rounded-full bg-yellow-400 block"></span>
                    <span>Get Paid</span>
                </div>
            </div>
            <div class="absolute bottom-10 right-10 w-14 h-14 border-r-4 border-b-4 border-yellow-400"></div>
        </div>

    </div>

    <script>
        const toggle = document.getElementById('togglePassword');
        const pwd = document.getElementById('password');
        toggle.addEventListener('click', () => {
            const isHidden = pwd.type === 'password';
            pwd.type = isHidden ? 'text' : 'password';
            toggle.querySelector('span').textContent = isHidden ? 'visibility_off' : 'visibility';
        });
    </script>

</body>
</html>