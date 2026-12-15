@php
    $tgUser = auth()->user();
    $tgRoles = collect();
    if ($tgUser) {
        $tgRoles = \Illuminate\Support\Facades\DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $tgUser->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        if ((int) $tgUser->usergroup_id === 7 && !$tgRoles->contains('PARENT')) $tgRoles->push('PARENT');
        if ((int) $tgUser->usergroup_id === 6 && !$tgRoles->contains('STUDENT')) $tgRoles->push('STUDENT');
    }
@php
    $tgIsOwner = \Illuminate\Support\Facades\DB::table('tagore_user_roles as ur')
        ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
        ->where('ur.user_id', auth()->id())->whereNull('ur.institution_id')
        ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
        ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
        ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
    $tgActive = fn ($patterns) => request()->is(...(array) $patterns) ? 'active' : '';
@endphp
<aside class="tg-sidebar tg-shell-sidebar" aria-label="Tagore workspace navigation">
    <div class="tg-side-label">Workspace</div>
    <a class="tg-side-link {{ request()->routeIs('tagore.dashboard') ? 'active' : '' }}" href="{{ route('tagore.dashboard') }}"><span class="tg-side-icon">⌂</span>Overview</a>
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/tasks*') }}" href="{{ route('tagore.tasks.index') }}"><span class="tg-side-icon">✓</span>Work management</a>
        <a class="tg-side-link {{ $tgActive('tagore/audits*') }}" href="{{ route('tagore.audits.index') }}"><span class="tg-side-icon">◉</span>Audit &amp; alerts</a>
        <a class="tg-side-link {{ $tgActive('tagore/staff/leave*') }}" href="{{ route('tagore.staff.leave') }}"><span class="tg-side-icon">◷</span>People &amp; leave</a>
    @endif
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/examinations*') }}" href="{{ route('tagore.examinations.index') }}"><span class="tg-side-icon">▤</span>Examinations</a>
        <a class="tg-side-link {{ $tgActive('tagore/homework*') }}" href="{{ route('tagore.homework.index') }}"><span class="tg-side-icon">▤</span>Homework &amp; assignments</a>
        <a class="tg-side-link {{ $tgActive('tagore/report-cards*') }}" href="{{ route('tagore.report-cards.index') }}"><span class="tg-side-icon">▤</span>NEP-HPC report cards</a>
    @endif
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/admissions*') }}" href="{{ route('tagore.admissions.index') }}"><span class="tg-side-icon">↗</span>Admissions</a>
    @endif
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/crm*') }}" href="{{ route('tagore.crm.index') }}"><span class="tg-side-icon">▦</span>CRM &amp; growth</a>
    @endif
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','ACCOUNTS'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/fees/manage*') }}" href="{{ route('tagore.fees.manage') }}"><span class="tg-side-icon">₹</span>Fee management</a>
    @endif
    @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/fees/accounts*') }}" href="{{ route('tagore.fees.accounts') }}"><span class="tg-side-icon">▤</span>Accounts &amp; collection</a>
    @endif
    @if($tgRoles->contains('CASHIER'))
        <a class="tg-side-link {{ $tgActive('tagore/cashier*') }}" href="{{ route('tagore.cashier.index') }}"><span class="tg-side-icon">₹</span>Cashier desk</a>
    @endif
    @if($tgRoles->contains('OWNER') || $tgRoles->intersect(['PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TRANSPORT','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER','LIBRARIAN'])->isNotEmpty())
        <div class="tg-side-label">Platform</div>
        @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
            <a class="tg-side-link {{ $tgActive('tagore/communication*') }}" href="{{ route('tagore.communication.index') }}"><span class="tg-side-icon">✉</span>Communication</a>
        @endif
        @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS'])->isNotEmpty())
            <a class="tg-side-link {{ $tgActive('tagore/reports*') }}" href="{{ route('tagore.reports.index') }}"><span class="tg-side-icon">▥</span>Reports &amp; analytics</a>
        @endif
        <a class="tg-side-link {{ $tgActive('tagore/operations*') }}" href="{{ route('tagore.operations.index') }}"><span class="tg-side-icon">⋮</span>All operations</a>
        <a class="tg-side-link {{ $tgActive('tagore/support*') }}" href="{{ route('tagore.support.index') }}"><span class="tg-side-icon">?</span>Support desk</a>
    @endif
    @if($tgRoles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','TEACHER','LIBRARIAN','STUDENT','PARENT'])->isNotEmpty())
        <a class="tg-side-link {{ $tgActive('tagore/library*') }}" href="{{ route('tagore.library.index') }}"><span class="tg-side-icon">▣</span>Library</a>
    @endif
    @if($tgIsOwner)
        <div class="tg-side-label">Administration</div>
        <a class="tg-side-link {{ $tgActive('tagore/administration*') }}" href="{{ route('tagore.admin') }}"><span class="tg-side-icon">⚙</span>Administration</a>
        <a class="tg-side-link {{ $tgActive('tagore/academic-structure*') }}" href="{{ route('tagore.academic.structure') }}"><span class="tg-side-icon">▦</span>Academic setup</a>
    @endif
</aside>