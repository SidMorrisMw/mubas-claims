<x-app-layout title="Onboard a lecturer">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? 'None' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Onboard a part-time lecturer</h1>
        <p class="text-sm text-gray-500 mt-1">
            @if ($timetableRecord)
                Give {{ $timetableRecord->teacher_name ?: $timetableRecord->username }} access to this system.
            @else
                Not yet in the timetable system? Give them access now. You can link them to a timetable record later once they appear.
            @endif
        </p>
    </div>

    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <form method="POST" action="{{ route('hod.lecturers.onboard.store') }}" class="space-y-5 max-w-md">
            @csrf

            @if ($timetableRecord)
                <input type="hidden" name="timetable_username" value="{{ $timetableRecord->username }}">

                <div>
                    <p class="text-sm text-gray-700 block mb-1.5">Name</p>
                    <p class="min-h-11 flex items-center w-full bg-[#f7f9fd] border border-gray-100 rounded-md px-3.5 text-sm text-gray-900">{{ $timetableRecord->teacher_name ?: 'Name not set' }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-700 block mb-1.5">Timetable username</p>
                    <p class="min-h-11 flex items-center w-full bg-[#f7f9fd] border border-gray-100 rounded-md px-3.5 text-sm text-gray-900 break-all">{{ $timetableRecord->username }}</p>
                </div>
            @else
                <div>
                    <label for="name" class="text-sm text-gray-700 block mb-1.5">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" placeholder="Full name" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                    @error('name')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            <div>
                <label for="email" class="text-sm text-gray-700 block mb-1.5">Email address</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="name@example.com" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                <p class="text-xs text-gray-500 mt-1">Their invite link will be sent here.</p>
                @error('email')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="qualification" class="text-sm text-gray-700 block mb-1.5">Qualification</label>
                <select id="qualification" name="qualification" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                    <option value="" disabled {{ old('qualification') ? '' : 'selected' }}>Select qualification</option>
                    <option value="PhD" {{ old('qualification') === 'PhD' ? 'selected' : '' }}>PhD</option>
                    <option value="Masters" {{ old('qualification') === 'Masters' ? 'selected' : '' }}>Master's degree</option>
                    <option value="Bachelors" {{ old('qualification') === 'Bachelors' ? 'selected' : '' }}>Bachelor's degree</option>
                </select>
                <p class="text-xs text-gray-500 mt-1">This sets their hourly rate. The lecturer can't change it themselves.</p>
                @error('qualification')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" name="teaches_odel" value="1" @checked(old('teaches_odel')) class="mt-0.5 w-4 h-4 accent-[#1c1669] rounded shrink-0">
                    <span class="text-sm text-gray-600">Teaches ODeL sessions</span>
                </label>
                <p class="text-xs text-gray-500 mt-1 ml-[1.625rem]">Lets them manually enter ODeL contact sessions on their claims. You can change this later from their account page.</p>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit" class="min-h-11 inline-flex items-center px-5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Send invite</button>
                <a href="{{ route('hod.lecturers') }}" class="min-h-11 inline-flex items-center text-sm text-gray-600 hover:text-gray-900">Cancel</a>
            </div>
        </form>
    </section>

</x-app-layout>
