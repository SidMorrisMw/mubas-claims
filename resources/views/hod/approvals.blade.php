<x-app-layout title="Approvals">
    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p id="banner-subtitle" class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? '—' }}</p>
        <h1 id="banner-title" class="text-xl font-bold text-gray-900 mt-0.5">Claims to review</h1>
        <p id="banner-desc" class="text-sm text-gray-500 mt-1">Check the hours and duties on each Form R.2704 before sending it to the Dean.</p>
    </div>

    <div class="flex gap-2">
        <button onclick="switchTab('queue')" id="btn-queue" class="bg-[#1c1669] text-white text-sm font-medium px-4 py-2 rounded-md transition cursor-pointer">Claims to review</button>
        <button onclick="switchTab('history')" id="btn-history" class="bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-md transition cursor-pointer">My own claims</button>
    </div>

    <div id="tab-queue-content" class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

        <div class="lg:col-span-2">
            <section class="bg-white rounded-xl border border-gray-100">
                <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900">Waiting for your decision</h2>
                    <span class="text-xs text-gray-500">{{ count($pending) }} claims</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                            <tr>
                                <th class="px-5 sm:px-6 py-3 font-medium">Claim</th>
                                <th class="px-4 py-3 font-medium">Lecturer</th>
                                <th class="px-4 py-3 font-medium text-right">Hours</th>
                                <th class="px-4 py-3 font-medium text-right">Amount</th>
                                <th class="px-5 sm:px-6 py-3 font-medium text-right">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($pending as $claim)
                                <tr class="hover:bg-gray-50/70 transition">
                                    <td class="px-5 sm:px-6 py-3.5 font-semibold text-gray-900">{{ $claim['id'] }}</td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-medium text-gray-900">{{ $claim['lecturer'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $claim['tier'] }} &middot; {{ $claim['dept'] }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 text-right text-gray-900">{{ (int) $claim['hours'] }}</td>
                                    <td class="px-4 py-3.5 text-right font-semibold text-gray-900">{{ $claim['total'] }}</td>
                                    <td class="px-5 sm:px-6 py-3.5 text-right">
                                        <button onclick="loadClaim('{{ $claim['key'] }}')" class="bg-[#1c1669] hover:bg-[#15114f] text-white text-xs font-semibold px-3 py-1.5 rounded-md transition cursor-pointer">Review</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="bg-white rounded-xl border border-gray-100 lg:sticky lg:top-8">
            <div class="px-5 py-4 border-b border-gray-100">
                <p class="text-xs text-gray-500">Reviewing</p>
                <h3 id="view-id" class="text-base font-bold text-gray-900 mt-0.5">{{ $pending[0]['id'] ?? '' }}</h3>
                <p id="view-lecturer" class="text-sm text-gray-500 mt-0.5">{{ $pending[0]['lecturer'] ?? '' }}</p>
            </div>

            <div class="p-5 space-y-4 text-sm">
                <div class="space-y-2.5">
                    <div class="flex justify-between"><span class="text-gray-600">Teaching</span><span id="view-hours" class="font-medium text-gray-900">{{ $pending[0]['hours'] ?? '' }}</span></div>
                    <div class="flex justify-between gap-4"><span class="text-gray-600">Extra duties</span><span id="view-extras" class="font-medium text-gray-900 text-right">{{ $pending[0]['extras'] ?? '' }}</span></div>
                    <div class="border-t border-gray-100 pt-2.5 flex justify-between">
                        <span class="font-semibold text-gray-900">Total</span>
                        <span id="view-total" class="font-bold text-[#1c1669]">{{ $pending[0]['total'] ?? '' }}</span>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label for="review-comments" class="text-sm text-gray-700 block">Comments</label>
                    <textarea id="review-comments" rows="3" placeholder="Add a reason if you are returning this claim" class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition"></textarea>
                </div>

                <div class="space-y-2">
                    <button onclick="triggerAction('approved')" class="w-full bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold py-2.5 rounded-md transition cursor-pointer">Approve and send to Dean</button>
                    <button onclick="triggerAction('returned')" class="w-full bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium py-2.5 rounded-md transition cursor-pointer">Return to lecturer</button>
                </div>
            </div>
        </aside>
    </div>

    <div id="tab-history-content" class="hidden">
        <section class="bg-white rounded-xl border border-gray-100">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">My own claims</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Claims you submitted for hours you taught outside your post</p>
                </div>
                <span class="text-xs text-gray-500 shrink-0">PhD tier &middot; MWK 35,000/hr</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                        <tr>
                            <th class="px-5 sm:px-6 py-3 font-medium">Claim</th>
                            <th class="px-4 py-3 font-medium">Period</th>
                            <th class="px-4 py-3 font-medium">Module</th>
                            <th class="px-4 py-3 font-medium text-right">Hours</th>
                            <th class="px-4 py-3 font-medium text-right">Amount</th>
                            <th class="px-5 sm:px-6 py-3 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @php $statusClasses = ['Paid' => 'bg-green-50 text-green-700', 'With Dean' => 'bg-amber-50 text-amber-700']; @endphp
                        @foreach ($ownClaims as $claim)
                            <tr class="hover:bg-gray-50/70 transition">
                                <td class="px-5 sm:px-6 py-3.5 font-semibold text-gray-900">{{ $claim['id'] }}</td>
                                <td class="px-4 py-3.5 text-gray-600">{{ $claim['period'] }}</td>
                                <td class="px-4 py-3.5 text-gray-600">{{ $claim['module'] }}</td>
                                <td class="px-4 py-3.5 text-right text-gray-900">{{ $claim['hours'] }}</td>
                                <td class="px-4 py-3.5 text-right font-semibold text-gray-900">{{ $claim['amount'] }}</td>
                                <td class="px-5 sm:px-6 py-3.5"><span class="{{ $statusClasses[$claim['status']] ?? 'bg-gray-100 text-gray-700' }} text-xs font-medium px-2.5 py-1 rounded-full">{{ $claim['status'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script>
        const claims = @json(collect($pending)->keyBy('key'));

        function loadClaim(key) {
            const data = claims[key];
            if (!data) return;
            document.getElementById('view-id').innerText = data.id;
            document.getElementById('view-lecturer').innerText = data.lecturer + " · " + data.dept;
            document.getElementById('view-hours').innerText = data.hours;
            document.getElementById('view-extras').innerText = data.extras;
            document.getElementById('view-total').innerText = data.total;
            document.getElementById('review-comments').value = "";
        }

        function triggerAction(decision) {
            const id = document.getElementById('view-id').innerText;
            const note = decision === 'approved'
                ? `Claim ${id} approved and sent to the Dean.`
                : `Claim ${id} returned to the lecturer for changes.`;
            alert(note);
            window.location.reload();
        }

        function switchTab(tab) {
            const queue = document.getElementById('tab-queue-content');
            const history = document.getElementById('tab-history-content');
            const btnQueue = document.getElementById('btn-queue');
            const btnHistory = document.getElementById('btn-history');
            const active = "bg-[#1c1669] text-white text-sm font-medium px-4 py-2 rounded-md transition cursor-pointer";
            const idle = "bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-md transition cursor-pointer";

            if (tab === 'queue') {
                queue.classList.remove('hidden');
                history.classList.add('hidden');
                btnQueue.className = active;
                btnHistory.className = idle;
                document.getElementById('banner-subtitle').innerText = "Head of Department · {{ auth()->user()->department_code ?? '—' }}";
                document.getElementById('banner-title').innerText = "Claims to review";
                document.getElementById('banner-desc').innerText = "Check the hours and duties on each Form R.2704 before sending it to the Dean.";
            } else {
                queue.classList.add('hidden');
                history.classList.remove('hidden');
                btnQueue.className = idle;
                btnHistory.className = active;
                document.getElementById('banner-subtitle').innerText = "{{ auth()->user()->name }}";
                document.getElementById('banner-title').innerText = "My own claims";
                document.getElementById('banner-desc').innerText = "Track the claims you have submitted for your own part-time teaching hours.";
            }
        }
    </script>
</x-app-layout>
