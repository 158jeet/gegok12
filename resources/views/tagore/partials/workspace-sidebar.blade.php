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

  {{-- Expanded discoverability: direct destinations for the deeper workflows in each role's workspace. --}}
  @if($tgRoles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.student-import.*') ? 'active' : '' }}" href="{{ route('tagore.student-import.index') }}"><span class="tg-side-icon">⇧</span>Student import &amp; migration</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.students.promotion.*') ? 'active' : '' }}" href="{{ route('tagore.students.promotion.index') }}"><span class="tg-side-icon">⇧</span>Student promotion</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.attendance.qr.*') ? 'active' : '' }}" href="{{ route('tagore.attendance.qr.index') }}"><span class="tg-side-icon">▦</span>QR attendance pass</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.admissions.create') ? 'active' : '' }}" href="{{ route('tagore.admissions.create') }}"><span class="tg-side-icon">＋</span>New admission enquiry</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.crm.telephony.*') ? 'active' : '' }}" href="{{ route('tagore.crm.telephony.index') }}"><span class="tg-side-icon">☎</span>Calling workspace</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.fieldwork.forms.*') ? 'active' : '' }}" href="{{ route('tagore.fieldwork.forms.index') }}"><span class="tg-side-icon">▤</span>Fieldwork forms</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.fieldwork.submissions.*') ? 'active' : '' }}" href="{{ route('tagore.fieldwork.submissions.review') }}"><span class="tg-side-icon">✓</span>Fieldwork review queue</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.syllabus.*') ? 'active' : '' }}" href="{{ route('tagore.syllabus.index') }}"><span class="tg-side-icon">▥</span>Syllabus &amp; coverage</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.knowledge.*') ? 'active' : '' }}" href="{{ route('tagore.knowledge.index') }}"><span class="tg-side-icon">⌕</span>Knowledge assistant</a>
  @endif
  @if($tgRoles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.import*') ? 'active' : '' }}" href="{{ route('tagore.fees.import') }}"><span class="tg-side-icon">⇧</span>Fee import &amp; reconciliation</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.reports.usage') ? 'active' : '' }}" href="{{ route('tagore.reports.usage') }}"><span class="tg-side-icon">◷</span>Usage analytics</a>
  @endif
  @if($tgRoles->contains('OWNER') && (int) config('tagore.fee_vault_owner_user_id', 0) > 0 && (int) auth()->id() === (int) config('tagore.fee_vault_owner_user_id'))
    <a class="tg-side-link {{ request()->routeIs('tagore.fees.vault*') ? 'active' : '' }}" href="{{ route('tagore.fees.vault') }}"><span class="tg-side-icon">⌕</span>Fee record vault</a>
  @endif
  @if($tgRoles->contains('OWNER'))
    <a class="tg-side-link {{ request()->routeIs('tagore.operations.undo.*') ? 'active' : '' }}" href="{{ route('tagore.operations.undo.index') }}"><span class="tg-side-icon">↶</span>Reversal &amp; undo centre</a>
  @endif
  @if($tgRoles->contains('CASHIER'))
    <a class="tg-side-link {{ request()->routeIs('tagore.cashier.family') ? 'active' : '' }}" href="{{ route('tagore.cashier.family') }}"><span class="tg-side-icon">♧</span>Family collection</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','HR','ACCOUNTS'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.payroll.index') ? 'active' : '' }}" href="{{ route('tagore.payroll.index') }}"><span class="tg-side-icon">₹</span>Payroll management</a>
  @endif
  @if($tgRoles->contains('PARENT'))
    <a class="tg-side-link {{ request()->routeIs('tagore.examinations.admit-cards.available') ? 'active' : '' }}" href="{{ route('tagore.examinations.admit-cards.available') }}"><span class="tg-side-icon">▤</span>Available admit cards</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.calendar') ? 'active' : '' }}" href="{{ route('tagore.parent.calendar') }}"><span class="tg-side-icon">▦</span>Family calendar &amp; events</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.timetable') ? 'active' : '' }}" href="{{ route('tagore.parent.timetable') }}"><span class="tg-side-icon">◷</span>Children's timetable</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.transport') ? 'active' : '' }}" href="{{ route('tagore.parent.transport') }}"><span class="tg-side-icon">🚌</span>Transport tracking</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.gallery') ? 'active' : '' }}" href="{{ route('tagore.parent.gallery') }}"><span class="tg-side-icon">▧</span>School gallery</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.online-exams') ? 'active' : '' }}" href="{{ route('tagore.parent.online-exams') }}"><span class="tg-side-icon">▤</span>Online exam results</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.documents') ? 'active' : '' }}" href="{{ route('tagore.parent.documents') }}"><span class="tg-side-icon">▣</span>Family documents</a>
    <a class="tg-side-link {{ request()->routeIs('tagore.parent.study-center') ? 'active' : '' }}" href="{{ route('tagore.parent.study-center') }}"><span class="tg-side-icon">▣</span>Study centre</a>
  @endif
  @if($tgRoles->contains('STUDENT'))
    <a class="tg-side-link {{ request()->routeIs('tagore.examinations.admit-cards.available') ? 'active' : '' }}" href="{{ route('tagore.examinations.admit-cards.available') }}"><span class="tg-side-icon">▤</span>Available admit cards</a>
  @endif
  @if($tgRoles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TEACHER','LIBRARIAN'])->isNotEmpty())
    <a class="tg-side-link {{ request()->routeIs('tagore.documents.index') ? 'active' : '' }}" href="{{ route('tagore.documents.index') }}"><span class="tg-side-icon">▣</span>Documents &amp; records</a>
  @endif
  @if($tgRoles->contains('OWNER'))
    <a class="tg-side-link {{ request()->routeIs('tagore.platform.*') ? 'active' : '' }}" href="{{ route('tagore.platform.index') }}"><span class="tg-side-icon">⚙</span>Group platform control</a>
  @endif
</aside>

<style>
.tg-side-group{margin:4px 0;border:1px solid #edf0f5;border-radius:10px;background:#fff;overflow:hidden}
.tg-side-group>summary{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:39px;padding:8px 10px;cursor:pointer;list-style:none;color:#475569;font-size:11px;font-weight:800}
.tg-side-group>summary::-webkit-details-marker{display:none}
.tg-side-group>summary:after{content:'⌄';color:#94a3b8;font-size:14px;transition:transform .15s}
.tg-side-group[open]>summary:after{transform:rotate(180deg)}
.tg-side-group-links{padding:0 6px 6px}
.tg-side-group .tg-side-link{margin:2px 0}
.tg-shell-sidebar .tg-side-link[hidden]{display:none!important}
.tg-global-search{display:flex;align-items:center;gap:8px;min-width:180px;max-width:290px;padding:8px 11px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;color:#64748b}
.tg-global-search input{width:100%;min-width:0;border:0;outline:0;background:transparent;color:#17243a;font:inherit;font-size:12px}
.tg-user-menu{position:relative}
.tg-user-menu>summary{display:flex;align-items:center;gap:8px;cursor:pointer;list-style:none}
.tg-user-menu>summary::-webkit-details-marker{display:none}
.tg-user-menu>summary:after{content:'⌄';color:#94a3b8;font-size:13px}
.tg-user-menu-panel{position:absolute;right:0;top:calc(100% + 9px);z-index:120;min-width:230px;padding:9px;background:#fff;border:1px solid #e5eaf1;border-radius:13px;box-shadow:0 16px 40px rgba(23,36,58,.15)}
.tg-user-menu-panel>a,.tg-user-menu-panel button{display:flex;width:100%;align-items:center;gap:9px;padding:9px 10px;border:0;border-radius:8px;background:transparent;color:#344256;text-decoration:none;text-align:left;font:inherit;font-size:12px;cursor:pointer}
.tg-user-menu-panel>a:hover,.tg-user-menu-panel button:hover{background:#f3f6fb}
.tg-user-menu-panel .tg-menu-divider{height:1px;background:#edf0f5;margin:6px 0}
.tg-user-menu-panel label{display:flex;align-items:center;gap:9px;padding:8px 10px;color:#526178;font-size:12px}
.tg-user-menu-panel input[type=checkbox]{accent-color:#315fda}
body.tg-compact-ui .tg-card,body.tg-compact-ui .tg-module,body.tg-compact-ui .tg-live-feed-item{padding:9px!important}
body.tg-compact-ui .tg-section{margin-top:12px!important}
body.tg-high-contrast-ui{filter:contrast(1.08)}
@media(max-width:760px){
 .tg-global-search{order:3;max-width:none;width:100%}
 .tg-user-menu-panel{right:0;left:auto}
 .tg-topbar.tg-user-menu-open,.tg-shell-topbar.tg-user-menu-open{overflow:visible!important;position:relative;z-index:140}
 .tg-side-group{flex:0 0 100%}
 .tg-shell-sidebar .tg-side-group-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.querySelector('.tg-shell-sidebar');
  if (sidebar && !sidebar.dataset.grouped) {
    sidebar.dataset.grouped = '1';
    const links = Array.from(sidebar.querySelectorAll(':scope > a.tg-side-link'));
    const overview = links.find(link => (link.textContent || '').trim().toLowerCase() === 'overview');
    const classify = text => {
      const value = text.toLowerCase();
      if (/student|admission|crm|family|campus visit|calling/.test(value)) return 'Students & admissions';
      if (/fee|cashier|account|payment|discount|payslip|collection/.test(value)) return 'Finance & accounts';
      if (/exam|homework|learning|course|olympiad|diary|meeting|report card|library|academic setup|syllabus|knowledge|timetable|study/.test(value)) return 'Academics & learning';
      if (/hostel|transport|inventory|asset|security|gallery|event|driver|fieldwork|campaign|operation/.test(value)) return 'Campus & engagement';
      if (/staff|leave|recruit|biometric|workspace|attendance|audit|payroll/.test(value)) return 'People & assurance';
      if (/communication|inbox|website|message|preference/.test(value)) return 'Communication & media';
      return 'Governance & reports';
    };
    const order = ['Students & admissions','Academics & learning','Finance & accounts','People & assurance','Campus & engagement','Communication & media','Governance & reports'];
    const grouped = new Map(order.map(name => [name, []]));
    links.forEach(link => {
      if (link === overview) return;
      const name = classify(link.textContent || '');
      grouped.get(name).push(link);
    });
    Array.from(sidebar.children).forEach(child => {
      if (child.classList.contains('tg-side-label') || child.matches('a.tg-side-link')) child.remove();
    });
    if (overview) sidebar.appendChild(overview);
    order.forEach(name => {
      const entries = grouped.get(name);
      if (!entries.length) return;
      const group = document.createElement('details');
      group.className = 'tg-side-group';
      const summary = document.createElement('summary');
      summary.textContent = name;
      const container = document.createElement('div');
      container.className = 'tg-side-group-links';
      entries.forEach(link => container.appendChild(link));
      group.append(summary, container);
      if (entries.some(link => link.classList.contains('active'))) group.open = true;
      sidebar.appendChild(group);
    });
  }

  const topbar = document.querySelector('.tg-topbar, .tg-shell-topbar');
  let actions = topbar?.querySelector('.tg-top-actions');
  const profileUrl = @json(route('tagore.profile.edit'));
  const logoutUrl = @json(route('logout'));
  const csrfToken = @json(csrf_token());
  const userName = @json(auth()->user()->name ?? 'User');
  if (topbar && !actions) {
    actions = document.createElement('div');
    actions.className = 'tg-top-actions';
    topbar.appendChild(actions);
  }
  if (actions) {
    if (!actions.querySelector('.tg-user')) {
      const user = document.createElement('div');
      user.className = 'tg-user';
      user.innerHTML = '<div class="tg-avatar"></div><span></span>';
      user.querySelector('.tg-avatar').textContent = (userName || 'U').trim().charAt(0).toUpperCase();
      user.querySelector('span').textContent = userName || 'User';
      actions.appendChild(user);
    }
    if (!actions.querySelector('a[href*="/profile"]')) {
      const profileLink = document.createElement('a');
      profileLink.className = 'tg-btn';
      profileLink.href = profileUrl;
      profileLink.textContent = 'Edit profile';
      actions.appendChild(profileLink);
    }
    if (!actions.querySelector('form[action*="logout"]')) {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = logoutUrl;
      form.style.margin = '0';
      form.innerHTML = '<input type="hidden" name="_token">';
      form.querySelector('input').value = csrfToken;
      const button = document.createElement('button');
      button.type = 'submit';
      button.className = 'tg-btn';
      button.textContent = 'Logout';
      form.appendChild(button);
      actions.appendChild(form);
    }
    let search = actions.querySelector('input[type="search"]');
    if (!search) {
      const label = document.createElement('label');
      label.className = 'tg-global-search';
      label.innerHTML = '<span aria-hidden="true">⌕</span><input type="search" aria-label="Search ERP sections and actions" placeholder="Search pages, tools & actions…" autocomplete="off">';
      actions.prepend(label);
      search = label.querySelector('input');
    }
    if (search && !search.id) search.id = 'tg-dashboard-search';

    const user = actions.querySelector('.tg-user');
    if (user && !actions.querySelector('.tg-user-menu')) {
      const profile = actions.querySelector('a[href*="/profile"]');
      const logout = actions.querySelector('form[action*="logout"]');
      const menu = document.createElement('details');
      menu.className = 'tg-user-menu';
      const summary = document.createElement('summary');
      summary.appendChild(user);
      const panel = document.createElement('div');
      panel.className = 'tg-user-menu-panel';
      if (profile) profile.textContent = 'Edit profile';
      panel.appendChild(profile);
      const controls = document.createElement('div');
      controls.className = 'tg-menu-divider';
      panel.appendChild(controls);
      panel.insertAdjacentHTML('beforeend', '<label><input type="checkbox" data-tg-compact> Compact layout</label><label><input type="checkbox" data-tg-contrast> Higher contrast</label>');
      if (logout) {
        panel.appendChild(document.createElement('div')).className = 'tg-menu-divider';
        panel.appendChild(logout);
      }
      menu.append(summary, panel);
      menu.addEventListener('toggle', () => {
        const bar = menu.closest('.tg-topbar, .tg-shell-topbar');
        if (bar) bar.classList.toggle('tg-user-menu-open', menu.open);
      });
      actions.appendChild(menu);
      const compact = panel.querySelector('[data-tg-compact]');
      const contrast = panel.querySelector('[data-tg-contrast]');
      compact.checked = localStorage.getItem('tagore-ui-compact') === '1';
      contrast.checked = localStorage.getItem('tagore-ui-contrast') === '1';
      document.body.classList.toggle('tg-compact-ui', compact.checked);
      document.body.classList.toggle('tg-high-contrast-ui', contrast.checked);
      compact.addEventListener('change', () => { document.body.classList.toggle('tg-compact-ui', compact.checked); localStorage.setItem('tagore-ui-compact', compact.checked ? '1' : '0'); });
      contrast.addEventListener('change', () => { document.body.classList.toggle('tg-high-contrast-ui', contrast.checked); localStorage.setItem('tagore-ui-contrast', contrast.checked ? '1' : '0'); });
    }

    if (search && !search.dataset.tgBound) {
      search.dataset.tgBound = '1';
      if (search.id !== 'tg-dashboard-search' || !document.getElementById('tg-search-status')) {
        const update = () => {
          const query = search.value.trim().toLocaleLowerCase();
          let matches = 0;
          document.querySelectorAll('.tg-shell-sidebar .tg-side-link, main a, main button, main .tg-list-item, main .tg-module').forEach(item => {
            const searchableText = ((item.textContent || '') + ' ' + (item.getAttribute('data-search') || '')).toLocaleLowerCase();
            const match = !query || searchableText.includes(query);
            item.hidden = !match;
            if (match && query) {
              matches++;
              const group = item.closest('.tg-side-group');
              if (group) group.open = true;
            }
          });
          document.querySelectorAll('.tg-side-group').forEach(group => {
            const visible = Array.from(group.querySelectorAll('.tg-side-link')).some(link => !link.hidden);
            group.hidden = !!query && !visible;
          });
          let status = document.getElementById('tg-global-search-status');
          if (!status) {
            status = document.createElement('p');
            status.id = 'tg-global-search-status';
            status.className = 'tg-search-status';
            status.setAttribute('role','status');
            status.setAttribute('aria-live','polite');
            actions.insertAdjacentElement('afterend', status);
          }
          status.hidden = !query;
          status.textContent = !query ? '' : (matches ? matches + ' matching destinations · press Esc to clear' : 'No matching destinations. Browse the section menus below.');
        };
        search.addEventListener('input', update);
        search.addEventListener('keydown', event => { if (event.key === 'Escape') { search.value=''; update(); search.blur(); } });
        update();
      }
    }
  }

  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key === '/') {
      const search = document.querySelector('.tg-topbar .tg-top-actions input[type="search"]');
      if (search) { event.preventDefault(); search.focus(); search.select(); }
    }
  });
});
</script>
