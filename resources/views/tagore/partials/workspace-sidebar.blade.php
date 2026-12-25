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
    $tgIsOwner = \Illuminate\Support\Facades\DB::table('tagore_user_roles as ur')
        ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
        ->where('ur.user_id', auth()->id())->whereNull('ur.institution_id')
        ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
        ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
        ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
    $tgDriverRecord = \Illuminate\Support\Facades\DB::table('tagore_transport_drivers as d')
        ->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')
        ->where('d.user_id', auth()->id())->where('d.status', 'active')
        ->where('i.status', 'active')->whereNull('i.deleted_at')->exists();
@endphp
<aside class="tg-sidebar tg-shell-sidebar" aria-label="Tagore workspace navigation">
  <div class="tg-side-label">Workspace</div>
  <a class="tg-side-link {{ request()->routeIs('tagore.dashboard') ? 'active' : '' }}" href="{{ route('tagore.dashboard') }}"><span class="tg-side-icon">⌂</span>Overview</a>
  <a class="tg-side-link {{ request()->routeIs('tagore.communication.preferences') ? 'active' : '' }}" href="{{ route('tagore.communication.preferences') }}"><span class="tg-side-icon">◉</span>Communication preferences</a>
  @if($tgDriverRecord)<a class="tg-side-link {{ request()->routeIs('tagore.driver.index') ? 'active' : '' }}" href="{{ route('tagore.driver.index') }}"><span class="tg-side-icon">🚌</span>Driver portal</a>@endif
  <a class="tg-side-link {{ request()->routeIs('tagore.audits.my') ? 'active' : '' }}" href="{{ route('tagore.audits.my') }}"><span class="tg-side-icon">✓</span>My audits</a>
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','TEACHER','ACCOUNTS','CASHIER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.students.index') || request()->routeIs('tagore.child') ? 'active' : '' }}" href="{{ route('tagore.students.index') }}"><span class="tg-side-icon">●</span>Student directory</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.audits.index') ? 'active' : '' }}" href="{{ route('tagore.audits.index') }}"><span class="tg-side-icon">◉</span>Audit & alerts</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.visits') ? 'active' : '' }}" href="{{ route('tagore.parent.visits') }}"><span class="tg-side-icon">🏫</span>Campus visit approvals</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.examinations.index') ? 'active' : '' }}" href="{{ route('tagore.examinations.index') }}"><span class="tg-side-icon">▤</span>Examinations</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.homework.index') ? 'active' : '' }}" href="{{ route('tagore.homework.index') }}"><span class="tg-side-icon">▤</span>Homework &amp; assignments</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.payroll.my-payslips') ? 'active' : '' }}" href="{{ route('tagore.payroll.my-payslips') }}"><span class="tg-side-icon">₹</span>My payslips</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.students.lifecycle.index') ? 'active' : '' }}" href="{{ route('tagore.students.lifecycle.index') }}"><span class="tg-side-icon">⇧</span>Student lifecycle &amp; promotion</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.attendance.corrections.index') ? 'active' : '' }}" href="{{ route('tagore.attendance.corrections.index') }}"><span class="tg-side-icon">✓</span>Attendance corrections</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.attendance.late-arrivals.index') ? 'active' : '' }}" href="{{ route('tagore.attendance.late-arrivals.index') }}"><span class="tg-side-icon">◷</span>Late-arrival register</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.tasks.index') ? 'active' : '' }}" href="{{ route('tagore.tasks.index') }}"><span class="tg-side-icon">✓</span>Work management</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.staff.leave') ? 'active' : '' }}" href="{{ route('tagore.staff.leave') }}"><span class="tg-side-icon">◷</span>People & leave</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','HR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.recruitment.index') ? 'active' : '' }}" href="{{ route('tagore.recruitment.index') }}"><span class="tg-side-icon">♙</span>Recruitment pipeline</a>
    @if($tgRoles->contains('HR'))<a class="tg-side-link {{ request()->routeIs('tagore.staff.leave') ? 'active' : '' }}" href="{{ route('tagore.staff.leave') }}"><span class="tg-side-icon">◷</span>People & leave</a>@endif
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','HR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.biometric.*') ? 'active' : '' }}" href="{{ route('tagore.biometric.index') }}"><span class="tg-side-icon">◉</span>Biometric devices</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.report-cards.index') ? 'active' : '' }}" href="{{ route('tagore.report-cards.index') }}"><span class="tg-side-icon">▤</span>NEP-HPC report cards</a>
  @endif
  @if($tgRoles->contains('CASHIER'))
    <a class="tg-side-link {{ request()->routeIs('tagore.cashier.index') ? 'active' : '' }}" href="{{ route('tagore.cashier.index') }}"><span class="tg-side-icon">₹</span>Cashier desk</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.cashier.fees') ? 'active' : '' }}" href="{{ route('tagore.cashier.fees') }}"><span class="tg-side-icon">▤</span>Fee assignments</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.admissions.index') ? 'active' : '' }}" href="{{ route('tagore.admissions.index') }}"><span class="tg-side-icon">↗</span>Admissions</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.crm.index') ? 'active' : '' }}" href="{{ route('tagore.crm.index') }}"><span class="tg-side-icon">▦</span>CRM & growth</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.manage') ? 'active' : '' }}" href="{{ route('tagore.fees.manage') }}"><span class="tg-side-icon">₹</span>Fee management</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.discount-requests.*') ? 'active' : '' }}" href="{{ route('tagore.fees.discount-requests.index') }}"><span class="tg-side-icon">⇄</span>Fee discount approvals</a>
  @endif
  @if($tgRoles->contains('TEACHER'))
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.discount-requests.*') ? 'active' : '' }}" href="{{ route('tagore.fees.discount-requests.index') }}"><span class="tg-side-icon">⇄</span>My fee discount requests</a>
  @endif  @if($tgRoles->contains('FEE_EDITOR'))
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.editor') ? 'active' : '' }}" href="{{ route('tagore.fees.editor') }}"><span class="tg-side-icon">₹</span>Fee editor</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.accounts') ? 'active' : '' }}" href="{{ route('tagore.fees.accounts') }}"><span class="tg-side-icon">▤</span>Accounts</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.staff.self') ? 'active' : '' }}" href="{{ route('tagore.staff.self') }}"><span class="tg-side-icon">●</span>My workspace</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','HOSTEL','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.learning.*') ? 'active' : '' }}" href="{{ route('tagore.learning.index') }}"><span class="tg-side-icon">▣</span>Learning &amp; courses</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.cbt.manage') || request()->routeIs('tagore.cbt.banks.*') || request()->routeIs('tagore.cbt.exams.*') ? 'active' : '' }}" href="{{ route('tagore.cbt.manage') }}"><span class="tg-side-icon">▤</span>Online exams &amp; question bank</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.olympiad.*') ? 'active' : '' }}" href="{{ route('tagore.olympiad.index') }}"><span class="tg-side-icon">★</span>Olympiad management</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.diary.*') ? 'active' : '' }}" href="{{ route('tagore.diary.index') }}"><span class="tg-side-icon">▤</span>Daily diary</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.meetings.*') ? 'active' : '' }}" href="{{ route('tagore.meetings.index') }}"><span class="tg-side-icon">◷</span>Parent–teacher meetings</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.hostel.*') ? 'active' : '' }}" href="{{ route('tagore.hostel.index') }}"><span class="tg-side-icon">⌂</span>Hostel &amp; boarding</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','TRANSPORT','TRANSPORT_INCHARGE'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.transport.*') ? 'active' : '' }}" href="{{ route('tagore.transport.index') }}"><span class="tg-side-icon">🚌</span>Transport &amp; fleet</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.inventory.*') ? 'active' : '' }}" href="{{ route('tagore.inventory.index') }}"><span class="tg-side-icon">▦</span>Inventory &amp; assets</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.security.*') ? 'active' : '' }}" href="{{ route('tagore.security.index') }}"><span class="tg-side-icon">◉</span>Campus security</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','MARKETING','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.gallery.*') ? 'active' : '' }}" href="{{ route('tagore.gallery.index') }}"><span class="tg-side-icon">▧</span>Events &amp; gallery</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.website.*') ? 'active' : '' }}" href="{{ route('tagore.website.index') }}"><span class="tg-side-icon">▧</span>Website CMS</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.fieldwork.*') ? 'active' : '' }}" href="{{ route('tagore.fieldwork.studio') }}"><span class="tg-side-icon">↗</span>Fieldwork &amp; campaigns</a>
  @endif
  @if($tgRoles->contains('PARENT'))
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.*') ? 'active' : '' }}" href="{{ route('tagore.parent.dashboard') }}"><span class="tg-side-icon">⌂</span>Family portal</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.diary.*') ? 'active' : '' }}" href="{{ route('tagore.diary.index') }}"><span class="tg-side-icon">▤</span>Daily learning diary</a>
  @endif
  @if($tgRoles->contains('STUDENT'))
    <a class="tg-side-link {{ request()->routeIs('tagore.cbt.*') ? 'active' : '' }}" href="{{ route('tagore.cbt.index') }}"><span class="tg-side-icon">▤</span>Online exam centre</a>
  @endif
  @if($tgRoles->contains('STUDENT'))
    <a class="tg-side-link {{ request()->routeIs('tagore.olympiad.*') ? 'active' : '' }}" href="{{ route('tagore.olympiad.index') }}"><span class="tg-side-icon">★</span>Olympiad events</a>
  @endif
  @if($tgRoles->intersect(['STUDENT','PARENT'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.homework.*') ? 'active' : '' }}" href="{{ route('tagore.homework.index') }}"><span class="tg-side-icon">▤</span>Homework &amp; assignments</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.meetings.*') ? 'active' : '' }}" href="{{ route('tagore.meetings.index') }}"><span class="tg-side-icon">◷</span>Parent–teacher meetings</a>
  @endif
  <a class="tg-side-link {{ request()->routeIs('tagore.inbox.*') ? 'active' : '' }}" href="{{ route('tagore.inbox.index') }}"><span class="tg-side-icon">✉</span>Inbox &amp; notifications</a>
  @if($tgRoles->contains('BRANCH_ADMIN'))
    <div class="tg-side-label">Branch administration</div>
    <a class="tg-side-link {{ request()->routeIs('tagore.branch-admin.*') ? 'active' : '' }}" href="{{ route('tagore.branch-admin.staff') }}"><span class="tg-side-icon">♙</span>Staff &amp; role access</a>
  @endif
  @if($tgIsOwner)
    <div class="tg-side-label">Administration</div>
    <a class="tg-side-link {{ request()->routeIs('tagore.admin') ? 'active' : '' }}" href="{{ route('tagore.admin') }}"><span class="tg-side-icon">⚙</span>Administration</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.academic.structure') ? 'active' : '' }}" href="{{ route('tagore.academic.structure') }}"><span class="tg-side-icon">▦</span>Academic setup</a>
  @endif
  @if($tgRoles->contains('OWNER') || $tgRoles->intersect(['PRINCIPAL','BRANCH_ADMIN','COORDINATOR','ACCOUNTS','HR','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER'])->isNotEmpty())
  <div class="tg-side-label">Platform</div>
  @if($tgRoles->contains('OWNER') || $tgRoles->intersect(['PRINCIPAL','BRANCH_ADMIN','COORDINATOR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.communication.index') ? 'active' : '' }}" href="{{ route('tagore.communication.index') }}"><span class="tg-side-icon">✉</span>Communication</a>
  @endif
  @if($tgRoles->contains('OWNER') || $tgRoles->intersect(['PRINCIPAL','BRANCH_ADMIN','COORDINATOR','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.reports.index') ? 'active' : '' }}" href="{{ route('tagore.reports.index') }}"><span class="tg-side-icon">▥</span>Reports</a>
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.reports.usage') ? 'active' : '' }}" href="{{ route('tagore.reports.usage') }}"><span class="tg-side-icon">◷</span>Usage analytics</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TEACHER','CASHIER','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.support.index') ? 'active' : '' }}" href="{{ route('tagore.support.index') }}"><span class="tg-side-icon">?</span>Support desk</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.operations.index') ? 'active' : '' }}" href="{{ route('tagore.operations.index') }}"><span class="tg-side-icon">⋮</span>All operations</a>
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER','LIBRARIAN'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.parity-workflows.index') ? 'active' : '' }}" href="{{ route('tagore.parity-workflows.index') }}"><span class="tg-side-icon">▤</span>Finance & workflows</a>
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS','HR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.device-integrations.index') ? 'active' : '' }}" href="{{ route('tagore.device-integrations.index') }}"><span class="tg-side-icon">⌁</span>Device integrations</a>
  @endif
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','TEACHER','LIBRARIAN','STUDENT','PARENT'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.library.index') ? 'active' : '' }}" href="{{ route('tagore.library.index') }}"><span class="tg-side-icon">▣</span>Library</a>
  @endif
</aside>