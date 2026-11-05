<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} - Sign In</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=block" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#eef2fb] min-h-screen flex items-center justify-center p-4 sm:p-6 md:p-8 antialiased" x-data="{ instructionsOpen: false }" x-effect="document.body.classList.toggle('overflow-y-hidden', instructionsOpen)">

    <div class="bg-white w-full max-w-[440px] md:max-w-[980px] rounded-xl shadow-lg overflow-hidden flex flex-col md:flex-row border border-gray-100">

        <!-- Left: form panel -->
        <div class="w-full md:w-[44%] p-7 sm:p-9 lg:p-8 flex flex-col justify-between">

            <div class="flex flex-col items-center text-center shrink-0">
                <picture>
                    <source type="image/webp" srcset="{{ asset('images/mubas-logo-192.webp') }}">
                    <img
                        src="{{ asset('images/mubas-logo-192.png') }}"
                        alt="MUBAS Crest Logo"
                        width="192" height="191"
                        class="h-20 md:h-24 w-auto object-contain mb-3 md:mb-4"
                    >
                </picture>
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

            <button
                type="button"
                x-ref="instructionsTrigger"
                x-on:click="instructionsOpen = true; $nextTick(() => $refs.instructionsClose.focus())"
                aria-haspopup="dialog"
                class="w-full flex items-center justify-between gap-3 bg-[#eef2fb] border border-[#d7e3f9] rounded-md px-4 py-3 mt-6 text-[#148bc2] text-sm font-medium hover:bg-[#e4ecfa] transition-colors text-left cursor-pointer"
            >
                <span>Read Login Instructions Here</span>
                <span class="material-symbols-outlined text-lg">open_in_new</span>
            </button>
        </div>

        <!-- Right: image panel -->
        <div class="hidden md:block flex-1 relative">
            {{-- Only md+ screens match a <source>; below that the img keeps its 1px placeholder and the photo is never fetched. --}}
            <picture>
                <source media="(min-width: 768px)" type="image/webp" srcset="{{ asset('images/lecturers-mubas-800.webp') }}">
                <source media="(min-width: 768px)" type="image/jpeg" srcset="{{ asset('images/lecturers-mubas-800.jpg') }}">
                <img
                    src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=="
                    alt="MUBAS Campus"
                    width="800" height="1200"
                    loading="lazy" decoding="async"
                    class="absolute inset-0 w-full h-full object-cover object-center"
                >
            </picture>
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

    <div
        id="loginInstructionsModal"
        x-show="instructionsOpen"
        style="display: none;"
        x-on:keydown.escape.window="if (instructionsOpen) { instructionsOpen = false; $refs.instructionsTrigger.focus() }"
        class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:py-10"
    >
        <div
            class="fixed inset-0 bg-gray-900/60"
            x-show="instructionsOpen"
            x-transition.opacity
            x-on:click="instructionsOpen = false; $refs.instructionsTrigger.focus()"
            aria-hidden="true"
        ></div>

        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="loginInstructionsTitle"
            x-show="instructionsOpen"
            x-transition
            class="relative bg-white rounded-xl shadow-xl w-full max-w-lg mx-auto max-h-[90vh] flex flex-col overflow-hidden"
        >
            <div class="shrink-0 flex items-center justify-between gap-3 px-5 py-4 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <span class="material-symbols-outlined text-2xl text-[#148bc2]">info</span>
                    <h2 id="loginInstructionsTitle" class="text-base font-bold text-gray-900">Login Instructions</h2>
                </div>
                <button
                    type="button"
                    x-ref="instructionsClose"
                    x-on:click="instructionsOpen = false; $refs.instructionsTrigger.focus()"
                    class="min-w-11 min-h-11 -mr-2 flex items-center justify-center text-gray-400 hover:text-gray-700 cursor-pointer"
                    aria-label="Close login instructions"
                >
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <div class="min-h-0 overflow-y-auto p-5 space-y-3">
                <section class="bg-[#eef2fb] border border-[#d7e3f9] rounded-lg p-4">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-[#1c1669]">
                        <span class="material-symbols-outlined text-lg">mark_email_read</span> First time signing in
                    </h3>
                    <p class="mt-1.5 text-sm text-gray-600">Your account is created for you by your Head of Department (lecturers) or the system administrator (other staff). Open the invitation email sent to you, click the link and set your password. The link expires after 7 days. After that, sign in with that email address and your password.</p>
                </section>

                <section class="bg-[#eef2fb] border border-[#d7e3f9] rounded-lg p-4">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-[#1c1669]">
                        <span class="material-symbols-outlined text-lg">school</span> Lecturers
                    </h3>
                    <p class="mt-1.5 text-sm text-gray-600">Sign in with your account email and password to submit and track your claims.</p>
                </section>

                <section class="bg-[#eef2fb] border border-[#d7e3f9] rounded-lg p-4">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-[#1c1669]">
                        <span class="material-symbols-outlined text-lg">fact_check</span> Heads of Department, Deans and Finance
                    </h3>
                    <p class="mt-1.5 text-sm text-gray-600">Sign in with your official account email. You will see the claims waiting for your action.</p>
                </section>

                <section class="bg-[#eef2fb] border border-[#d7e3f9] rounded-lg p-4">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-[#1c1669]">
                        <span class="material-symbols-outlined text-lg">lock_reset</span> Forgot your password
                    </h3>
                    <p class="mt-1.5 text-sm text-gray-600">Use Forgot Password on the login page. A reset link will be emailed to you.</p>
                </section>

                <section class="bg-[#eef2fb] border border-[#d7e3f9] rounded-lg p-4">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-[#1c1669]">
                        <span class="material-symbols-outlined text-lg">support_agent</span> Need help
                    </h3>
                    <p class="mt-1.5 text-sm text-gray-600">Contact the system administrator. Lecturers can also ask their Head of Department to resend an expired invitation.</p>
                </section>
            </div>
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