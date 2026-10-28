@php
    $short = 'md:min-h-12 md:py-3 md:[@media(max-height:760px)]:min-h-9 md:[@media(max-height:760px)]:py-1.5';
    $activeClass = 'flex items-center gap-3 min-h-11 px-3.5 py-2.5 bg-white/10 rounded-md text-sm font-medium '.$short;
    $idleClass = 'flex items-center gap-3 min-h-11 px-3.5 py-2.5 rounded-md text-sm text-blue-100 hover:bg-white/10 transition '.$short;
@endphp

@if ($user->isLecturer())
    <a href="{{ route('lecturer.dashboard') }}" class="{{ request()->routeIs('lecturer.dashboard') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">dashboard</span> Dashboard
    </a>
    <a href="{{ route('lecturer.claims.create') }}" class="{{ request()->routeIs('lecturer.claims.create') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">note_add</span> New claim
    </a>
    <a href="{{ route('lecturer.claims.track') }}" class="{{ request()->routeIs('lecturer.claims.track') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">timeline</span> Track claim
    </a>
    <a href="{{ route('reports.show') }}" class="{{ request()->routeIs('reports.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">assessment</span> Reports
    </a>
@elseif ($user->isHod())
    <a href="{{ route('hod.approvals') }}" class="{{ request()->routeIs('hod.approvals') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">rate_review</span> Claims to review
    </a>
    <a href="{{ route('hod.approvals.history') }}" class="{{ request()->routeIs('hod.approvals.history') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">history</span> History
    </a>
    <a href="{{ route('hod.lecturers') }}" class="{{ request()->routeIs('hod.lecturers*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">person_add</span> Part-time lecturers
    </a>
    <a href="{{ route('reports.show') }}" class="{{ request()->routeIs('reports.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">assessment</span> Reports
    </a>
@elseif ($user->isDean())
    <a href="{{ route('dean.approvals') }}" class="{{ request()->routeIs('dean.approvals') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">fact_check</span> Claims to review
    </a>
    <a href="{{ route('dean.approvals.history') }}" class="{{ request()->routeIs('dean.approvals.history') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">history</span> History
    </a>
    <a href="{{ route('reports.show') }}" class="{{ request()->routeIs('reports.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">assessment</span> Reports
    </a>
@elseif ($user->isFinance())
    <a href="{{ route('finance.approvals') }}" class="{{ request()->routeIs('finance.approvals') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">payments</span> Claims to pay
    </a>
    <a href="{{ route('finance.approvals.history') }}" class="{{ request()->routeIs('finance.approvals.history') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">history</span> History
    </a>
    <a href="{{ route('reports.show') }}" class="{{ request()->routeIs('reports.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">assessment</span> Reports
    </a>
@elseif ($user->isAdmin())
    <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">admin_panel_settings</span> Dashboard
    </a>
    <a href="{{ route('admin.rates.index') }}" class="{{ request()->routeIs('admin.rates.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">payments</span> Hourly rates
    </a>
    <a href="{{ route('admin.semesters.index') }}" class="{{ request()->routeIs('admin.semesters.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">calendar_month</span> Semesters
    </a>
    <a href="{{ route('admin.periods.index') }}" class="{{ request()->routeIs('admin.periods.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">event_busy</span> Non-teaching days
    </a>
    <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">group</span> Users
    </a>
    <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">history</span> Audit log
    </a>
@endif

{{--
    Every role needs a way to reach the profile page — lecturers set bank
    details there (submission is blocked without them), and HOD/Dean/
    Finance upload their signature there. Shared across all roles rather
    than repeated in each branch above.
--}}
<div class="pt-4 mt-4 border-t border-white/10 [@media(max-height:760px)]:pt-2 [@media(max-height:760px)]:mt-2">
    <a href="{{ route('profile.edit') }}" class="{{ request()->routeIs('profile.edit') ? $activeClass : $idleClass }}">
        <span class="material-symbols-outlined text-lg">person</span> Profile
    </a>
</div>
