@php
    $isManager = $managerCommand['is_manager'];
    $roleLabel = $roles->map(fn($r) => ucwords(strtolower(str_replace('_',' ',$r))))->implode(' · ');
    $hour = (int) now()->format('H');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard · Tagore ERP</title><link rel="icon" type="image/webp" href="{{ asset('uploads/tgi-logo.webp') }}"><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261204-ui-refresh1' }}">
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}">
</head>
<body class="tg-app">
<div class="tg-shell">
<header class="tg-topbar">
  <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
    <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Tagore Group of Institutions</span></div>
  </a>
  <div class="tg-top-actions">
    <label class="tg-search" for="tg-dashboard-search" style="display:flex;align-items:center;gap:8px">⌕ <input id="tg-dashboard-search" type="search" placeholder="Search dashboard modules and items…" aria-label="Search dashboard modules and visible items" autocomplete="off" style="min-width:0;width:220px;border:0;outline:0;background:transparent;color:inherit;font:inherit"></label>
    <div class="tg-user"><div class="tg-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'T',0,1)) }}</div><span>{{ auth()->user()->name ?? 'User' }}</span></div>
    <a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a>
    <form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button type="submit" class="tg-btn" dusk="tagore-logout" aria-label="Log out of Tagore ERP">Logout</button></form>
  </div>
</header>

<p id="tg-search-status" class="tg-search-status" role="status" aria-live="polite" hidden></p>
<div class="tg-layout">
@include('tagore.partials.workspace-sidebar')

<main class="tg-main">
  <section class="tg-hero">
    <h1>{{ $greeting }}, {{ auth()->user()->name ?? 'there' }}.</h1>
    <p>{{ $roleLabel ?: 'Tagore ERP user' }} · @if($roles->contains('PARENT'))Your family, fees and school updates in one place.@elseif($roles->contains('STUDENT'))Your learning, attendance and school updates in one place.@else Your school operations, people, academics and finance in one workspace.@endif</p>
    <div class="tg-hero-actions">
      @if($roles->contains('CASHIER'))
        <a class="tg-btn primary" href="{{ route('tagore.cashier.index') }}">Open cashier desk</a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
        <a class="tg-btn primary" href="{{ route('tagore.admissions.create') }}">＋ New admission</a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
        <a class="tg-btn" href="{{ route('tagore.tasks.index') }}">Create task</a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER'])->isNotEmpty())
        <a class="tg-btn" href="{{ route('tagore.fees.accounts') }}">Open accounts</a>
      @endif
      @if($roles->contains('PARENT'))
        <a class="tg-btn primary" href="{{ route('tagore.parent.dashboard') }}">My children</a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty() || $roles->contains('PARENT'))
        <a class="tg-btn" href="{{ route('tagore.diary.index') }}">Daily diary</a>
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
        <a class="tg-btn" href="{{ route('tagore.fieldwork.studio') }}">Admissions fieldwork</a>
      @endif
      @endif
    </div>
  </section>

  @include('tagore.partials.live-feed', ['items' => $dashboardPanels['live_feed'] ?? collect()])

  @if($roles->contains('PARENT'))
  <section class="tg-grid" aria-label="Family dashboard summary">
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">My children</span><span class="tg-kpi-icon">●</span></div><div class="tg-kpi-value">{{ number_format($stats['children']) }}</div><div class="tg-kpi-meta">Linked student accounts</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Fee items due</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">{{ number_format($stats['pending_fees']) }}</div><div class="tg-kpi-meta">Pending, partial or overdue items</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Open feedback</span><span class="tg-kpi-icon">✉</span></div><div class="tg-kpi-value">{{ number_format($stats['open_feedback']) }}</div><div class="tg-kpi-meta">Your requests awaiting review</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Schools</span><span class="tg-kpi-icon">⌂</span></div><div class="tg-kpi-value">{{ number_format($stats['institutions']) }}</div><div class="tg-kpi-meta">Institutions linked to your family</div></div>
  </section>
    <section class="tg-section" aria-label="Family shortcuts">
    <div class="tg-section-head"><div><h2>Family shortcuts</h2><p>Open the most-used services for your linked children and family account.</p></div></div>
    <div class="tg-module-grid tg-dashboard-launch-grid">
      <a class="tg-module" data-search="Fee wallet payments balance outstanding" href="{{ route('tagore.fees.wallet') }}"><span class="tg-module-icon">?</span><strong>Fee wallet</strong><small>View family fee balances and payments</small></a>
      <a class="tg-module" data-search="Daily diary learning notes" href="{{ route('tagore.diary.index') }}"><span class="tg-module-icon">?</span><strong>Daily diary</strong><small>Class notes and learning updates</small></a>
      <a class="tg-module" data-search="My timetable periods subjects" href="{{ route('tagore.parent.timetable') }}"><span class="tg-module-icon">?</span><strong>My timetable</strong><small>Weekly periods and teachers</small></a>
      <a class="tg-module" data-search="Transport tracking bus GPS" href="{{ route('tagore.parent.transport') }}"><span class="tg-module-icon">&#128652;</span><strong>Transport tracking</strong><small>Route, vehicle and latest GPS signal</small></a>
      <a class="tg-module" data-search="Homework assignments" href="{{ route('tagore.homework.index') }}"><span class="tg-module-icon">?</span><strong>Homework</strong><small>Assignments and due work</small></a>
      <a class="tg-module" data-search="Messages inbox notifications" href="{{ route('tagore.inbox.index') }}"><span class="tg-module-icon">?</span><strong>Messages</strong><small>Notices and school communication</small></a>
      <a class="tg-module" data-search="Parent teacher meetings" href="{{ route('tagore.meetings.index') }}"><span class="tg-module-icon">?</span><strong>Parent meetings</strong><small>Schedule and meeting history</small></a>
      <a class="tg-module" data-search="Library books issue returns" href="{{ route('tagore.library.index') }}"><span class="tg-module-icon">?</span><strong>Library</strong><small>Books and reading resources</small></a>
    </div>
  </section>
  @elseif(!$roles->contains('STUDENT'))
  <section class="tg-grid" aria-label="Institution dashboard summary">
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Students</span><span class="tg-kpi-icon">●</span></div><div class="tg-kpi-value">{{ number_format($erp['students']) }}</div><div class="tg-kpi-meta">Across your visible institutions</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Staff</span><span class="tg-kpi-icon">♙</span></div><div class="tg-kpi-value">{{ number_format($erp['staff']) }}</div><div class="tg-kpi-meta">{{ $erp['departments'] }} active departments</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Fee outstanding</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">₹{{ number_format($erp['fee_outstanding'],0) }}</div><div class="tg-kpi-meta">Pending, partial & overdue</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Active work</span><span class="tg-kpi-icon">✓</span></div><div class="tg-kpi-value">{{ number_format($erp['active_tasks']) }}</div><div class="tg-kpi-meta">{{ $erp['pending_leave'] }} leave requests pending</div></div>
    @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Attendance today</span><span class="tg-kpi-icon">✓</span></div><div class="tg-kpi-value">{{ $erp['attendance_rate_today'] === null ? '—' : number_format($erp['attendance_rate_today'],1).'%' }}</div><div class="tg-kpi-meta">{{ number_format($erp['attendance_present_today']) }} present · {{ number_format($erp['attendance_total_today']) }} entries</div></div>
    @endif
  </section>

  @if(!$roles->contains('STUDENT'))
  <section class="tg-section tg-dashboard-hub">
    <div class="tg-dashboard-hub-main">
    <div class="tg-section-head"><div><h2>{{ $roles->contains('PARENT') ? 'Family shortcuts' : 'Ecosystem hub' }}</h2><p>{{ $roles->contains('PARENT') ? 'Quick access to your children’s school information.' : 'Common actions arranged around how your team actually works.' }}</p></div></div>
    <div class="tg-module-grid tg-dashboard-launch-grid">
      @if($roles->contains('PARENT'))
      <a class="tg-module" href="{{ route('tagore.parent.dashboard') }}"><div class="tg-module-icon">●</div><b>My children</b><span>Statements, school details and family links</span></a>
      <a class="tg-module" href="{{ route('tagore.fees.wallet') }}"><div class="tg-module-icon">₹</div><b>Fee wallet</b><span>Review balances and available payment options</span></a>
      <a class="tg-module" href="{{ route('tagore.diary.index') }}"><div class="tg-module-icon">▤</div><b>Daily diary</b><span>School notices and day-to-day updates</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.examinations.index') }}"><div class="tg-module-icon">▤</div><b>Examinations & results</b><span>Schedules, marks entry, moderation and published results</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS','CASHIER'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.students.index') }}"><div class="tg-module-icon">●</div><b>Student directory</b><span>Search students, class lists and open complete profiles</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.admissions.index') }}"><div class="tg-module-icon">↗</div><b>Admissions CRM</b><span>{{ $erp['admission_leads'] }} leads · {{ $erp['pending_leads'] }} need follow-up</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','ACCOUNTS'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.fees.manage') }}"><div class="tg-module-icon">₹</div><b>Fee management</b><span>Fee structures, demands and assignments</span></a>
      @endif
      @if($roles->contains('FEE_EDITOR'))
      <a class="tg-module" href="{{ route('tagore.fees.editor') }}"><div class="tg-module-icon">₹</div><b>Fee editor</b><span>Adjust fee records and manage fee-editing tasks</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.fees.accounts') }}"><div class="tg-module-icon">▤</div><b>Accounts</b><span>Collections, receipts and reconciliation</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.tasks.index') }}"><div class="tg-module-icon">✓</div><b>Work management</b><span>Assignments, progress, reviews and recurring work</span></a>
      <a class="tg-module" href="{{ route('tagore.staff.self') }}"><div class="tg-module-icon">●</div><b>My workspace</b><span>Your leave, attendance and staff actions</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.staff.leave') }}"><div class="tg-module-icon">◷</div><b>People & leave</b><span>Review staff requests and workforce activity</span></a>
      @endif
      @if($globalOwner)
      <a class="tg-module" href="{{ route('tagore.admin') }}"><div class="tg-module-icon">⚙</div><b>Administration</b><span>Institutions, roles and departments</span></a>
      <a class="tg-module" href="{{ route('tagore.academic.structure') }}"><div class="tg-module-icon">▦</div><b>Academic setup</b><span>Streams, sections and academic years</span></a>
      @endif
      @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.communication.index') }}"><div class="tg-module-icon">✉</div><b>Communications</b><span>Announcements, campaigns and parent communication</span></a>
      @endif
      @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','ACCOUNTS'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.reports.index') }}"><div class="tg-module-icon">▥</div><b>Reports & analytics</b><span>Turn operational data into decisions</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.website.index') }}"><b>Website CMS</b><span>Build institution pages, preview drafts and publish approved content</span></a>
      @endif
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.crm.index') }}"><b>CRM and calling</b><span>Manage admissions pipeline, follow-ups and telephony workflows</span></a>
      @endif

      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER'])->isNotEmpty())
      <a class="tg-module" href="{{ route('tagore.operations.index') }}"><div class="tg-module-icon">⋮</div><b>All operations</b><span>Transport, inventory, payroll, security, hostel and more</span></a>
      @endif

    </div>
    </div>
    @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
    <aside class="tg-card tg-dashboard-activity" aria-label="Recent audit activity">
      <div class="tg-section-head"><div><h3>Recent activity</h3><p>Latest fee, admissions and control activity permitted for your role</p></div>@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<a class="tg-kpi-link" href="{{ route('tagore.audits.index') }}">Audit log →</a>@endif</div>
      <div class="tg-list">
        @forelse($dashboardPanels['recent_activity'] as $event)
          <div class="tg-list-item">
            <div><div class="tg-list-title">{{ ucwords(str_replace('_',' ', $event->event_type)) }}</div><div class="tg-list-meta">{{ $event->summary }} · {{ $event->institution }} · {{ $event->actor ?: 'System' }}</div></div>
            <span class="tg-status">{{ \Carbon\Carbon::parse($event->occurred_at)->diffForHumans() }}</span>
          </div>
        @empty
          <div class="tg-empty"><strong>No recent audit activity</strong><span>Verified operational events will appear here as staff complete checks and reviews.</span></div>
        @endforelse
      </div>
    </aside>
    @endif
  </section>
  @endif

  @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
  <section class="tg-section tg-two" aria-label="School attendance performance">
    <div class="tg-card" style="padding:18px">
      <div class="tg-section-head"><div><h3>Attendance today</h3><p>Live attendance-register entries for your permitted institution or assigned classes</p></div><span class="tg-status {{ $erp['attendance_rate_today'] === null ? 'warning' : ($erp['attendance_rate_today'] >= 90 ? 'success' : 'warning') }}">{{ $erp['attendance_rate_today'] === null ? 'No records' : $erp['attendance_rate_today'].'%' }}</span></div>
      @if($erp['attendance_rate_today'] !== null)
        <div style="display:flex;align-items:baseline;gap:10px;margin:12px 0"><strong style="font-size:34px;letter-spacing:-.04em">{{ number_format($erp['attendance_rate_today'],1) }}%</strong><span class="tg-list-meta">{{ number_format($erp['attendance_present_today']) }} present of {{ number_format($erp['attendance_total_today']) }} session entries</span></div>
        <div style="height:10px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ min(100,max(0,$erp['attendance_rate_today'])) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
      @else
        <div class="tg-empty"><strong>No attendance has been recorded today</strong><span>The metric will populate after teachers or authorised staff submit the attendance register.</span></div>
      @endif
    </div>
    <div class="tg-card" style="padding:18px">
      <div class="tg-section-head"><div><h3>Attendance trend</h3><p>Daily present-session percentage · last {{ $analyticsDays }} days</p></div><span class="tg-list-meta">Source: attendance register</span></div>
      <div class="tg-list">
        @foreach($erp['attendance_trend'] as $day)
          <div class="tg-list-item" style="gap:12px">
            <span class="tg-list-meta" style="min-width:78px">{{ \Carbon\Carbon::parse($day->day)->format('D, d M') }}</span>
            <div style="flex:1;min-width:60px;height:8px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ $day->rate === null ? 0 : min(100,max(0,$day->rate)) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
            <strong style="min-width:52px;text-align:right;font-size:12px">{{ $day->rate === null ? '—' : number_format($day->rate,1).'%' }}</strong>
          </div>
        @endforeach
      </div>
    </div>
  </section>
  @endif
  @if($erp['can_view_finance'] || $erp['can_view_admissions'] || $erp['can_view_academics'])
  <section class="tg-section tg-three" aria-label="Operational trends">
    @if($erp['can_view_finance'])
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head">
          <div><h3>Fee collection trend</h3><p>Successful receipts · last {{ $analyticsDays }} days</p></div>
          <a class="tg-kpi-link" href="{{ route('tagore.fees.manage') }}">Fee ledger →</a>
        </div>
        @php
          $feePeak = max(1, (float) $erp['fee_trend']->max('amount'));
        @endphp
        <div class="tg-list">
          @foreach($erp['fee_trend'] as $day)
            <div class="tg-list-item" style="gap:10px">
              <span class="tg-list-meta" style="min-width:66px">{{ \Carbon\Carbon::parse($day->day)->format('d M') }}</span>
              <div style="flex:1;min-width:45px;height:8px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ min(100,($day->amount/$feePeak)*100) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
              <strong style="min-width:70px;text-align:right;font-size:12px">₹{{ number_format($day->amount,0) }}</strong>
            </div>
          @endforeach
        </div>
      </div>
    @endif
    @if($erp['can_view_admissions'])
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head">
          <div><h3>Admissions trend</h3><p>New leads created · last {{ $analyticsDays }} days</p></div>
          <a class="tg-kpi-link" href="{{ route('tagore.admissions.index') }}">Admissions →</a>
        </div>
        @php
          $leadPeak = max(1, (int) $erp['admissions_trend']->max('total'));
        @endphp
        <div class="tg-list">
          @foreach($erp['admissions_trend'] as $day)
            <div class="tg-list-item" style="gap:10px">
              <span class="tg-list-meta" style="min-width:66px">{{ \Carbon\Carbon::parse($day->day)->format('d M') }}</span>
              <div style="flex:1;min-width:45px;height:8px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ min(100,($day->total/$leadPeak)*100) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
              <strong style="min-width:32px;text-align:right;font-size:12px">{{ $day->total }}</strong>
            </div>
          @endforeach
        </div>
      </div>
    @endif
    @if($erp['can_view_academics'])
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head">
          <div><h3>Academic publication trend</h3><p>Published subject results · last {{ $analyticsDays }} days</p></div>
          <a class="tg-kpi-link" href="{{ route('tagore.examinations.index') }}">Examinations →</a>
        </div>
        @php
          $resultPeak = max(1, (int) $erp['academic_trend']->max('total'));
        @endphp
        <div class="tg-list">
          @foreach($erp['academic_trend'] as $day)
            <div class="tg-list-item" style="gap:10px">
              <span class="tg-list-meta" style="min-width:66px">{{ \Carbon\Carbon::parse($day->day)->format('d M') }}</span>
              <div style="flex:1;min-width:45px;height:8px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ min(100,($day->total/$resultPeak)*100) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
              <strong style="min-width:32px;text-align:right;font-size:12px">{{ $day->total }}</strong>
            </div>
          @endforeach
        </div>
        <div class="tg-divider"></div>
        <div class="tg-section-head">
          <div><h4>Syllabus coverage</h4><p>{{ $erp['syllabus_coverage']['completed'] }} of {{ $erp['syllabus_coverage']['planned'] }} planned sessions completed</p></div>
          <a class="tg-kpi-link" href="{{ route('tagore.syllabus.index') }}">Coverage plan →</a>
        </div>
        <div style="display:flex;align-items:center;gap:12px;margin:10px 0">
          <strong style="font-size:26px">{{ number_format($erp['syllabus_coverage']['percent'],1) }}%</strong>
          <span class="tg-list-meta">{{ $erp['syllabus_coverage']['approved'] }} units approved · {{ $erp['syllabus_coverage']['submitted'] }} awaiting approval · {{ $erp['syllabus_coverage']['units'] }} active units</span>
        </div>
        <div style="height:9px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ min(100,$erp['syllabus_coverage']['percent']) }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
        @if($erp['syllabus_by_subject']->isNotEmpty())
          <div class="tg-list" style="margin-top:12px">
            @foreach($erp['syllabus_by_subject'] as $subject)
              <div class="tg-list-item"><span class="tg-list-meta">{{ $subject->subject_name }}</span><strong>{{ $subject->completed }} / {{ $subject->planned }} sessions</strong></div>
            @endforeach
          </div>
        @else
          <div class="tg-empty"><strong>No syllabus plan recorded</strong><span>Add subject units and planned sessions to start tracking curriculum pacing.</span></div>
        @endif
      </div>
    @endif
  </section>
  @endif
  @else
  <section class="tg-card" style="padding:20px;margin-bottom:18px">
    <div class="tg-section-head">
      <div><h2>Your student workspace</h2><p>Your account is signed in. Use the student portal for classes, assignments, homework and results.</p></div>
      <a class="tg-btn primary" href="{{ url('/student/dashboard') }}">Open student portal →</a>
      <a class="tg-btn" href="{{ route('tagore.results.student', auth()->id()) }}">My published results</a>
    </div>
  </section>
  @endif

  @if($globalOwner && $ownerConsole)
  <section class="tg-section" aria-label="Platform Owner command centre">
    <div class="tg-section-head">
      <div><span class="tg-eyebrow">Platform Owner · Group-wide</span><h2>Group control centre</h2><p>One view of every active institution, consolidated collections and platform operations.</p></div>
      <div class="tg-actions">
        <a class="tg-btn primary" href="{{ route('tagore.admin') }}">Institutions & access</a>
        <a class="tg-btn" href="{{ route('tagore.reports.index') }}">Group reports</a>
        <a class="tg-btn" href="{{ route('tagore.reports.usage') }}">Usage analytics</a>
      </div>
    </div>
    <div class="tg-grid" aria-label="Group finance and portfolio summary">
      <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Group fee collections</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">₹{{ number_format($erp['fee_collected'],0) }}</div><div class="tg-kpi-meta">Recorded payments across active institutions<br><a class="tg-kpi-link" href="{{ url('/tagore/accounts/fees/manage') }}">Open fee ledger →</a></div></div>
      <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Outstanding fees</span><span class="tg-kpi-icon">◷</span></div><div class="tg-kpi-value">₹{{ number_format($erp['fee_outstanding'],0) }}</div><div class="tg-kpi-meta">Pending, partial and overdue balances<br><a class="tg-kpi-link" href="{{ url('/tagore/accounts/fees/manage') }}">Review dues →</a></div></div>
      <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Collection rate</span><span class="tg-kpi-icon">↗</span></div><div class="tg-kpi-value">{{ $ownerConsole['collection_rate'] }}%</div><div class="tg-kpi-meta">Collected ÷ collected plus outstanding<br><a class="tg-kpi-link" href="{{ route('tagore.reports.index') }}">Open group reports →</a></div></div>
      <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Active institutions</span><span class="tg-kpi-icon">⌂</span></div><div class="tg-kpi-value">{{ $ownerConsole['institutions']->count() }}</div><div class="tg-kpi-meta">{{ number_format($erp['students']) }} students · {{ number_format($erp['staff']) }} staff<br><a class="tg-kpi-link" href="{{ route('tagore.admin') }}">Manage institutions →</a></div></div>
    </div>
    <details class="tg-card tg-details" style="padding:18px;margin-top:14px" aria-label="Group data freshness">
      <summary><span>Data source freshness</span><span class="tg-list-meta">Latest persisted update per source · Checked {{ now()->format('d M Y, H:i') }}</span></summary>
      <div class="tg-list">
        @foreach(['institutions' => 'Institution registry', 'students' => 'Student records', 'staff' => 'Staff assignments', 'fees' => 'Fee obligations', 'admissions' => 'Admissions leads', 'tasks' => 'Operational tasks', 'audits' => 'Audit instances', 'alerts' => 'Operational alerts', 'communications' => 'Communication deliveries', 'login_events' => 'User sign-in events'] as $source => $label)
          <div class="tg-list-item"><div><div class="tg-list-title">{{ $label }}</div><div class="tg-list-meta">Latest persisted update</div></div><span class="tg-list-meta">{{ $ownerConsole['freshness'][$source] ? \Carbon\Carbon::parse($ownerConsole['freshness'][$source])->format('d M Y, H:i') : 'No source data' }}</span></div>
        @endforeach
      </div>
    </details>
    <details class="tg-card tg-details" style="padding:18px;margin-top:14px" aria-label="Detailed group insights">
      <summary><span>More group insights</span><span class="tg-list-meta">Institution portfolio, runtime health, assurance, alerts and activity</span></summary>
    <div class="tg-two">
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Institution portfolio</h3><p>Live operating signals by school and institution</p></div><span class="tg-status success">Group view</span></div>
        <div class="tg-module-grid">
          @forelse($ownerConsole['institutions'] as $unit)
            <article class="tg-module">
              <b>{{ $unit->display_name }}</b>
              <span>{{ $unit->school_name }} · Active</span>
              <div class="tg-three">
                <div><div class="tg-kpi-label">Students</div><strong>{{ number_format($unit->students) }}</strong></div>
                <div><div class="tg-kpi-label">Staff</div><strong>{{ number_format($unit->staff) }}</strong></div>
                <div><div class="tg-kpi-label">Open leads</div><strong>{{ number_format($unit->pending_leads) }}</strong></div>
              </div>
              <div class="tg-list-meta">Collected ₹{{ number_format($unit->collected,0) }} · Due ₹{{ number_format($unit->outstanding,0) }} · {{ $unit->active_tasks }} active tasks<br>Audits today {{ $unit->audits_verified }}/{{ $unit->audits_today }} verified · {{ $unit->open_alerts }} open alerts</div>
            </article>
          @empty
            <div class="tg-empty"><strong>No active institutions</strong><span>Activate an institution from Administration to include it in the group view.</span></div>
          @endforelse
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Platform runtime & health</h3><p>Live application probes; host-only services are shown as unverified until connected</p></div><span class="tg-status {{ $ownerConsole['platform_health']['overall_status'] === 'healthy' ? 'success' : ($ownerConsole['platform_health']['overall_status'] === 'critical' ? 'danger' : 'warning') }}">{{ ucfirst($ownerConsole['platform_health']['overall_status']) }}</span></div>
        <div class="tg-list">
          @foreach($ownerConsole['platform_health']['checks'] as $check)
            <div class="tg-list-item">
              <div><div class="tg-list-title">{{ $check['label'] }}</div><div class="tg-list-meta">{{ $check['detail'] }}</div></div>
              <span class="tg-status {{ $check['status'] === 'healthy' ? 'success' : ($check['status'] === 'critical' ? 'danger' : 'warning') }}">{{ ucfirst(str_replace('_',' ',$check['status'])) }}</span>
            </div>
          @endforeach
          <div class="tg-list-item"><div><div class="tg-list-title">Environment</div><div class="tg-list-meta">Current application environment</div></div><span class="tg-status">{{ ucfirst($ownerConsole['environment']) }}</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Queue driver</div><div class="tg-list-meta">Background job configuration</div></div><span class="tg-status">{{ $ownerConsole['queue_driver'] }}</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Cache store</div><div class="tg-list-meta">Application cache configuration</div></div><span class="tg-status">{{ $ownerConsole['cache_store'] }}</span></div>
        </div>
        <div class="tg-divider"></div>
        <div class="tg-module-grid">
          <a class="tg-module" href="{{ route('tagore.platform.index') }}"><b>Platform services</b><span>CMS, integrations, automation and CCTV connector status</span></a>
          <a class="tg-module" href="{{ route('tagore.website.index') }}"><b>Website CMS</b><span>Build institution pages, preview drafts and publish approved content</span></a>
          <a class="tg-module" href="{{ route('tagore.crm.index') }}"><b>CRM and calling</b><span>Manage admissions pipeline, follow-ups and telephony workflows</span></a>
          <a class="tg-module" href="{{ route('tagore.communication.index') }}"><b>Communications</b><span>Coordinate parent, student and staff messaging</span></a>
          <a class="tg-module" href="{{ route('tagore.support.index') }}"><b>Support desk</b><span>Track tickets, ownership, SLA targets and internal notes</span></a>
          <a class="tg-module" href="{{ route('tagore.operations.index') }}"><b>Operations hub</b><span>Inventory, transport, hostel, documents and group workflows</span></a>
          <a class="tg-module" href="{{ route('tagore.performance') }}"><b>Performance monitor</b><span>Inspect application request and runtime performance</span></a>
          <a class="tg-module" href="{{ route('tagore.biometric.index') }}"><b>Device registry</b><span>Manage institution-scoped biometric device mappings</span></a>
        </div>
        <p class="tg-list-meta">Global controls are Owner-only. Principals and institution teams retain their assigned institution scope.</p>
      </div>
    </div>
    <section class="tg-card tg-portfolio-comparison" aria-label="Institution comparison">
      <div class="tg-section-head"><div><h3>Institution comparison</h3><p>Side-by-side group performance, largest institutions first</p></div><a class="tg-btn" href="{{ route('tagore.reports.index') }}">Open detailed reports</a></div>
      <div class="tg-table-wrap">
        <table class="tg-table">
          <thead><tr><th>Institution</th><th>Students</th><th>Staff</th><th>Collected</th><th>Outstanding</th><th>Audits verified</th><th>Open alerts</th></tr></thead>
          <tbody>
            @forelse($ownerConsole['institutions']->sortByDesc('students') as $unit)
              <tr>
                <td><strong>{{ $unit->display_name }}</strong></td>
                <td>{{ number_format($unit->students) }}</td>
                <td>{{ number_format($unit->staff) }}</td>
                <td>₹{{ number_format($unit->collected, 0) }}</td>
                <td>₹{{ number_format($unit->outstanding, 0) }}</td>
                <td>{{ number_format($unit->audits_verified) }} / {{ number_format($unit->audits_today) }}</td>
                <td><span class="tg-status {{ $unit->open_alerts ? 'warning' : 'success' }}">{{ number_format($unit->open_alerts) }}</span></td>
              </tr>
            @empty
              <tr><td colspan="7">No active institutions are available for comparison.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
    <div class="tg-two">
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Operational assurance</h3><p>Today's scheduled checks and independent verification</p></div><div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><a class="tg-btn" href="{{ route('tagore.audits.index') }}">Open audit queue</a><span class="tg-status {{ $ownerConsole['audit_summary']['failed'] ? 'danger' : ($ownerConsole['audit_summary']['overdue'] ? 'warning' : '') }}">{{ $ownerConsole['audit_summary']['scheduled'] ? 'Daily controls' : 'Not scheduled' }}</span></div></div>
        <div class="tg-grid">
          <div class="tg-kpi"><div class="tg-kpi-label">Scheduled today</div><div class="tg-kpi-value">{{ number_format($ownerConsole['audit_summary']['scheduled']) }}</div></div>
          <div class="tg-kpi"><div class="tg-kpi-label">Independently verified</div><div class="tg-kpi-value">{{ number_format($ownerConsole['audit_summary']['verified']) }}</div></div>
          <div class="tg-kpi"><div class="tg-kpi-label">Awaiting review / submission</div><div class="tg-kpi-value">{{ number_format($ownerConsole['audit_summary']['awaiting']) }}</div></div>
          <div class="tg-kpi"><div class="tg-kpi-label">Failed / overdue</div><div class="tg-kpi-value">{{ number_format($ownerConsole['audit_summary']['failed'] + $ownerConsole['audit_summary']['overdue']) }}</div></div>
        </div>
        @if(!$ownerConsole['audit_summary']['scheduled'])
          <p class="tg-list-meta">No audit instances are scheduled for today. An empty schedule is not a verified healthy result.</p>
        @endif
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Priority alerts</h3><p>Open high-severity operational exceptions</p></div><span class="tg-status {{ $ownerConsole['critical_alerts'] ? 'danger' : ($ownerConsole['open_alerts'] ? 'warning' : '') }}">{{ $ownerConsole['critical_alerts'] }} critical · {{ $ownerConsole['open_alerts'] }} open</span></div>
        <div class="tg-list">
          @forelse($ownerConsole['priority_alerts'] as $alert)
            <div class="tg-list-item">
              <div><div class="tg-list-title">{{ $alert->title }}</div><div class="tg-list-meta">{{ $alert->institution ?: 'Group-wide' }} · {{ $alert->assignee ?: 'Unassigned' }} · {{ $alert->status }}</div></div>
              <span class="tg-status {{ $alert->severity === 'critical' ? 'danger' : 'warning' }}">{{ ucfirst($alert->severity) }}</span>
            </div>
          @empty
            <div class="tg-empty"><strong>No open high or critical alerts recorded</strong><span>This reflects the alert register only; routine controls and data freshness still require review.</span></div>
          @endforelse
        </div>
      </div>
    </div>
        <div class="tg-card" style="padding:18px;margin-top:14px">
      <div class="tg-section-head"><div><h3>Messaging budget alerts</h3><p>Institution monthly spend against configured low-balance thresholds</p></div><span class="tg-status {{ $ownerConsole['messaging_budget_alerts']->isNotEmpty() ? 'warning' : '' }}">{{ $ownerConsole['messaging_budget_alerts']->count() }} institutions</span></div>
      <div class="tg-list">
        @forelse($ownerConsole['messaging_budget_alerts'] as $budgetAlert)
          @php $budgetRemaining = (float) $budgetAlert->monthly_budget - (float) $budgetAlert->month_spend; @endphp
          <div class="tg-list-item"><div><div class="tg-list-title">{{ $budgetAlert->display_name }}</div><div class="tg-list-meta">Spend ₹{{ number_format((float) $budgetAlert->month_spend, 2) }} of ₹{{ number_format((float) $budgetAlert->monthly_budget, 2) }} · threshold ₹{{ number_format((float) $budgetAlert->low_balance_threshold, 2) }}</div></div><span class="tg-status warning">Remaining ₹{{ number_format($budgetRemaining, 2) }}</span></div>
        @empty
          <div class="tg-empty"><strong>No messaging budget thresholds breached</strong><span>Configured institution budgets are checked against this month's charged delivery costs.</span></div>
        @endforelse
      </div>
    </div>
    <div class="tg-card" style="padding:18px;margin-top:14px" aria-label="Predictive operations signals">
      <div class="tg-section-head"><div><h3>Forward-looking operations signals</h3><p>Transparent rule-based estimates from the last 30 days and currently overdue records</p></div><span class="tg-status">Source-backed</span></div>
      <div class="tg-grid">
        <div class="tg-kpi"><div class="tg-kpi-label">Month-end collection run-rate</div><div class="tg-kpi-value">₹{{ number_format($ownerConsole['risk_signals']['collection_projection'], 0) }}</div><div class="tg-kpi-meta">MTD net ₹{{ number_format($ownerConsole['risk_signals']['month_to_date_collection'], 0) }} + trailing 30-day daily average ₹{{ number_format($ownerConsole['risk_signals']['daily_collection_run_rate'], 0) }} × {{ $ownerConsole['risk_signals']['days_remaining'] }} remaining days · <a href="{{ url('/tagore/accounts/fees') }}">Open ledger</a></div></div>
        <div class="tg-kpi"><div class="tg-kpi-label">Fees overdue 30+ days</div><div class="tg-kpi-value">{{ number_format($ownerConsole['risk_signals']['fee_arrears_obligations']) }}</div><div class="tg-kpi-meta">₹{{ number_format($ownerConsole['risk_signals']['fee_arrears_amount'], 0) }} outstanding · <a href="{{ url('/tagore/accounts/fees/manage') }}">Review fees</a></div></div>
        <div class="tg-kpi"><div class="tg-kpi-label">Overdue admission follow-ups</div><div class="tg-kpi-value">{{ number_format($ownerConsole['risk_signals']['overdue_admission_followups']) }}</div><div class="tg-kpi-meta">Scheduled activities not marked complete · <a href="{{ url('/tagore/admissions') }}">Review leads</a></div></div>
        <div class="tg-kpi"><div class="tg-kpi-label">Mess stock at / below reorder</div><div class="tg-kpi-value">{{ number_format($ownerConsole['risk_signals']['mess_low_stock_items']) }}</div><div class="tg-kpi-meta">Estimated replenishment gap ₹{{ number_format($ownerConsole['risk_signals']['mess_reorder_gap_value'], 0) }} · <a href="{{ url('/tagore/parity-workflows') }}">Review procurement</a></div></div>
      </div>
      <p class="tg-list-meta">The collection figure is a run-rate estimate, not a guaranteed forecast: month-to-date net receipts plus the average daily net receipts over the trailing 30 calendar days multiplied by remaining calendar days. Refunds are deducted. Other signals are threshold counts, not AI-generated conclusions.</p>
    </div>
    <div class="tg-two">
      <div class="tg-card" style="padding:18px">
      <div class="tg-section-head"><div><h3>Recent operational activity</h3><p>Append-only audit events from scheduled assurance workflows</p></div></div>
      <div class="tg-list">
        @forelse($ownerConsole['recent_activity'] as $event)
          <div class="tg-list-item">
            <div><div class="tg-list-title">{{ ucwords(str_replace('_',' ', $event->event_type)) }}</div><div class="tg-list-meta">{{ $event->institution }} · {{ $event->template_code }} · {{ $event->actor ?: 'System' }}</div></div>
            <span class="tg-status">{{ \Carbon\Carbon::parse($event->occurred_at)->format('d M, h:i A') }}</span>
          </div>
        @empty
          <div class="tg-empty"><strong>No audit activity recorded yet</strong><span>Activity appears here as scheduled controls are generated, submitted and independently reviewed.</span></div>
        @endforelse
      </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Recent sign-ins</h3><p>Latest recorded sign-in events across the Tagore Group</p></div></div>
        <div class="tg-list">
          @forelse($ownerConsole['recent_sign_ins'] as $signIn)
            <div class="tg-list-item">
              <div><div class="tg-list-title">{{ $signIn->name }}</div><div class="tg-list-meta">{{ $signIn->institution ?: 'Group-level account' }}</div></div>
              <span class="tg-status">{{ \Carbon\Carbon::parse($signIn->login_at)->format('d M, h:i A') }}</span>
            </div>
          @empty
            <div class="tg-empty"><strong>No sign-ins recorded yet</strong><span>New recorded sign-ins will appear here.</span></div>
          @endforelse
        </div>
      </div>
    </div>
    </details>
  </section>
  @endif

  @if(!$roles->contains('PARENT') && !$roles->contains('STUDENT') && $roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
  <section class="tg-section" aria-label="Live school operations">
    <div class="tg-section-head">
      <div><h2>Live school operations</h2><p>Today's attendance, fee follow-ups, timetable and campus activity from your permitted institutions.</p></div>
      <span class="tg-status">Updated {{ now()->format('h:i A') }}</span>
    </div>
    <details class="tg-card tg-details" style="padding:18px" aria-label="Detailed live school operations">
      <summary><span>View live operational details</span><span class="tg-list-meta">Attendance, fee follow-ups, timetable, events and transport</span></summary>
    <div class="tg-two" style="margin-top:14px">
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Class-wise attendance today</h3><p>Present and absent entries recorded in the attendance register</p></div>@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<a class="tg-kpi-link" href="{{ route('tagore.attendance.corrections.index') }}">Attendance corrections →</a>@endif</div>
        @forelse($dashboardPanels['class_attendance'] as $class)
          <div class="tg-list-item">
            <div style="min-width:110px"><div class="tg-list-title">{{ $class->class_name ?: 'Unassigned class' }} {{ $class->section_name }}</div><div class="tg-list-meta">{{ $class->present }} present · {{ $class->absent }} absent</div></div>
            <div style="flex:1;min-width:60px;height:8px;background:var(--tg-line);border-radius:99px;overflow:hidden"><div style="height:100%;width:{{ $class->total ? min(100,($class->present/$class->total)*100) : 0 }}%;background:var(--tg-accent,#2563eb);border-radius:99px"></div></div>
            <strong style="font-size:12px">{{ $class->total ? number_format(($class->present/$class->total)*100,1).'%' : '—' }}</strong>
          </div>
        @empty
          <div class="tg-empty"><strong>No class attendance recorded today</strong><span>Class summaries appear after the attendance register is submitted.</span></div>
        @endforelse
      </div>
      @if($erp['can_view_finance'])
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Top outstanding fee balances</h3><p>Students with the highest unpaid balances</p></div><a class="tg-kpi-link" href="{{ route('tagore.fees.manage') }}">Review dues →</a></div>
        @forelse($dashboardPanels['due_students'] as $due)
          <div class="tg-list-item">
            <div><div class="tg-list-title">{{ $due->student_name }}</div><div class="tg-list-meta">{{ $due->registration_number ?: 'No admission number' }} · {{ $due->class_name ?: 'Class not assigned' }} {{ $due->section_name }}</div></div>
            <strong style="font-size:13px">₹{{ number_format((float)$due->outstanding,0) }}</strong>
          </div>
        @empty
          <div class="tg-empty"><strong>No outstanding fee balances</strong><span>There are no pending, partial or overdue obligations in your permitted institutions.</span></div>
        @endforelse
      </div>
      @endif
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Today's timetable</h3><p>Scheduled class periods for today</p></div><a class="tg-kpi-link" href="{{ route('tagore.parity-workflows.index') }}">Timetable →</a></div>
        @forelse($dashboardPanels['today_timetable'] as $slot)
          <div class="tg-list-item">
            <div><div class="tg-list-title">{{ $slot->subject_name ?: 'Class period' }} · {{ $slot->class_name }} {{ $slot->section_name }}</div><div class="tg-list-meta">{{ $slot->teacher_name ?: 'Teacher not assigned' }} · {{ $slot->room ?: 'Room not set' }}</div></div>
            <span class="tg-status">{{ \Carbon\Carbon::parse($slot->starts_at)->format('h:i A') }}–{{ \Carbon\Carbon::parse($slot->ends_at)->format('h:i A') }}</span>
          </div>
        @empty
          <div class="tg-empty"><strong>No timetable periods configured for today</strong><span>Once the weekly timetable is set up, today's classes appear here.</span></div>
        @endforelse
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Upcoming campus events</h3><p>Published events scheduled from today onwards</p></div><a class="tg-kpi-link" href="{{ route('tagore.gallery.index') }}">Events & gallery →</a></div>
        @forelse($dashboardPanels['upcoming_events'] as $event)
          <div class="tg-list-item">
            <div><div class="tg-list-title">{{ $event->title }}</div><div class="tg-list-meta">{{ $event->location ?: 'Campus' }} · {{ ucfirst($event->category ?: 'Event') }}</div></div>
            <span class="tg-status">{{ \Carbon\Carbon::parse($event->start_date)->format('d M, h:i A') }}</span>
          </div>
        @empty
          <div class="tg-empty"><strong>No upcoming events scheduled</strong><span>New school events will appear here once published.</span></div>
        @endforelse
      </div>
      @if($roles->intersect(['OWNER','PRINCIPAL','TRANSPORT','TRANSPORT_INCHARGE'])->isNotEmpty())
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Transport trips in progress</h3><p>Internal trip register; live GPS depends on an external device/provider</p></div><a class="tg-kpi-link" href="{{ route('tagore.transport.index') }}">Fleet →</a></div>
        @forelse($dashboardPanels['active_trips'] as $trip)
          <div class="tg-list-item"><div><div class="tg-list-title">{{ $trip->registration_no }} · {{ $trip->route_name }}</div><div class="tg-list-meta">{{ ucfirst($trip->vehicle_type) }} · Started {{ $trip->started_at ? \Carbon\Carbon::parse($trip->started_at)->format('h:i A') : 'time unavailable' }}</div></div><span class="tg-status success">In progress</span></div>
        @empty
          <div class="tg-empty"><strong>No active transport trips</strong><span>Trips appear here when an authorised staff member starts a route.</span></div>
        @endforelse
      </div>
      @endif
    </div>
    </details>
  </section>
  @endif

  @if($isManager)
  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Command center</h2><p>What needs attention today, without digging through modules.</p></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.tasks.index') }}">Open work board →</a></div></div>
    <div class="tg-two">
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h2>Needs attention</h2><p>Priority work across your institutions</p></div><span class="tg-status {{ $stats['overdue_tasks'] ? 'danger' : 'success' }}">{{ $stats['overdue_tasks'] ? $stats['overdue_tasks'].' overdue' : 'On track' }}</span></div>
        <div class="tg-list">
        @forelse($managerCommand['action_items']->take(6) as $item)
          <a class="tg-list-item" style="text-decoration:none" href="{{ route('tagore.tasks.index') }}">
            <div><div class="tg-list-title">{{ $item->title }}</div><div class="tg-list-meta">{{ $item->department ?: 'General' }} · {{ $item->assignee ?: 'Unassigned' }}</div></div>
            <span class="tg-status {{ $item->status === 'blocked' ? 'danger' : (($item->due_at && strtotime($item->due_at) < time()) ? 'warning' : '') }}">{{ ucfirst(str_replace('_',' ',$item->status)) }}</span>
          </a>
        @empty
          <div class="tg-empty"><strong>Everything is clear</strong><span>No urgent work is waiting for attention.</span></div>
        @endforelse
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h2>Workload</h2><p>Last {{ $analyticsDays }} days</p></div><span class="tg-status success">{{ $managerCommand['analytics']['completion_rate'] }}% completion</span></div>
        <div class="tg-chart">
        @php $maxTrend=max(1,(int)$managerCommand['workload_trend']->max('created')); @endphp
        @foreach($managerCommand['workload_trend']->take(14) as $day)
          <div class="tg-bar-wrap"><div class="tg-bar" title="{{ $day->created }} created / {{ $day->completed }} completed" style="height:{{ max(5,min(100,($day->created/$maxTrend)*100)) }}%"></div><span class="tg-bar-label">{{ date('d',strtotime($day->day)) }}</span></div>
        @endforeach
        </div>
        <div class="tg-three">
          <div><div class="tg-kpi-label">Created</div><strong>{{ $managerCommand['analytics']['created'] }}</strong></div>
          <div><div class="tg-kpi-label">Completed</div><strong>{{ $managerCommand['analytics']['completed'] }}</strong></div>
          <div><div class="tg-kpi-label">Net</div><strong>{{ $managerCommand['analytics']['net'] }}</strong></div>
        </div>
      </div>
    </div>
  </section>
  @endif

  @if($isManager && $managerCommand['followups']->isNotEmpty())
  <section class="tg-section">
    <div class="tg-section-head">
      <div><h2>Pending manager follow-ups</h2><p>People and work items that need a management decision.</p></div>
      <span class="tg-status warning">{{ $managerCommand['followups']->count() }} open</span>
    </div>
    <div class="tg-card" style="padding:18px">
      <div class="tg-list">
      @foreach($managerCommand['followups']->take(6) as $followup)
        <div class="tg-list-item">
          <div>
            <div class="tg-list-title">{{ $followup->task_title ?: 'Manager follow-up' }}</div>
            <div class="tg-list-meta">{{ $followup->employee_name }} · {{ $followup->notes ?: ucfirst(str_replace('_',' ', $followup->outcome)) }}</div>
          </div>
          <span class="tg-status {{ $followup->state === 'overdue' ? 'danger' : 'warning' }}">{{ ucfirst($followup->state) }}</span>
        </div>
      @endforeach
      </div>
    </div>
  </section>
  @endif



  @if(!$roles->contains('STUDENT') && !$roles->contains('PARENT'))
  <section class="tg-section" aria-label="Full school module directory">
    <details class="tg-card tg-details" style="padding:18px">
      <summary><span>Browse all school operations</span><span class="tg-list-meta">Complete role-scoped module directory</span></summary>
    <div class="tg-section-head" style="margin-top:16px">
      <div><span class="tg-eyebrow">School workspace · role-scoped</span><h2>All school operations</h2><p>One connected workspace for academics, students, finance, people and campus services. Your active role controls which modules are available.</p></div>
      <span class="tg-status success">Live module directory</span>
    </div>
    <div class="tg-two">
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Academics & learning</h3><p>Teaching, assessment and academic delivery</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.examinations.index') }}"><b>Examinations & results</b><span>Exam setup, marks entry, moderation and published results</span></a>
          <a class="tg-module" href="{{ route('tagore.cbt.manage') }}"><b>Online examinations</b><span>Question banks, exam publishing, candidate analytics and results</span></a>
          <a class="tg-module" href="{{ route('tagore.learning.index') }}"><b>Learning centre</b><span>Courses, learning content, enrolment and progress</span></a>
          <a class="tg-module" href="{{ route('tagore.diary.index') }}"><b>Daily diary</b><span>Class updates and parent-facing school communication</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.students.lifecycle.index') }}"><b>Student lifecycle</b><span>Promotion, withdrawal, transfer, re-admission and audited reversal</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.fieldwork.studio') }}"><b>Forms & fieldwork</b><span>Build forms, launch campaigns and review submissions</span></a>
          @endif
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Students, admissions & growth</h3><p>Enquiries through enrolment and family engagement</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS','CASHIER'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.students.index') }}"><b>Student directory</b><span>Search the authorised roster and open complete student profiles</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.admissions.index') }}"><b>Admissions pipeline & campus visits</b><span>Lead assignment, follow-ups, visit scheduling, conversion and family linking</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.crm.index') }}"><b>CRM & relationships</b><span>Accounts, contacts, opportunities, campaigns and cases</span></a>
          <a class="tg-module" href="{{ route('tagore.crm.telephony.index') }}"><b>Calling workspace</b><span>Click-to-call, agent setup and call dispositions</span></a>
          @endif
          @if($roles->contains('PARENT'))
          <a class="tg-module" href="{{ route('tagore.parent.dashboard') }}"><b>Family portal</b><span>All linked children, school updates and fee obligations</span></a>
          @endif
          @if($roles->contains('STUDENT'))
          <a class="tg-module" href="{{ url('/student/dashboard') }}"><b>Student portal</b><span>Learning, assignments and published results</span></a>
          @endif
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Finance & workforce</h3><p>Collections, controls, payroll and staff services</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.fees.manage') }}"><b>Fee management</b><span>Fee structures, demands, assignments and bulk generation</span></a>
          <a class="tg-module" href="{{ route('tagore.fees.accounts') }}"><b>Accounts & collection</b><span>Counter payments, receipts, reconciliation and refunds</span></a>
          <a class="tg-module" href="{{ route('tagore.fees.import') }}"><b>Fee import & migration</b><span>Legacy fee imports, mapping and reconciliation</span></a>
          @endif
          @if($roles->contains('CASHIER'))
          <a class="tg-module" href="{{ route('tagore.cashier.index') }}"><b>Cashier desk</b><span>Daily counter, partial collections and due reminders</span></a>
          @endif
          @if($roles->contains('FEE_EDITOR'))
          <a class="tg-module" href="{{ route('tagore.fees.editor') }}"><b>Fee editor</b><span>Controlled fee adjustments and year closure</span></a>
          @endif
          @if($roles->intersect(['OWNER','ACCOUNTS','HR'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.payroll.index') }}"><b>Payroll & HR finance</b><span>Payroll runs, approvals, payment status and payslips</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','HR','TEACHER'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.staff.self') }}"><b>My staff workspace</b><span>Personal leave and staff actions</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.staff.leave') }}"><b>People & leave approvals</b><span>Review institutional staff requests</span></a>
          @endif
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Campus & facilities</h3><p>Physical operations, safety and infrastructure</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','ACCOUNTS','MESS_INCHARGE','HOSTEL_SUPERINTENDENT'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.inventory.index') }}"><b>Inventory & purchasing</b><span>Vendors, stock, purchase orders, receipts and assets</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','TRANSPORT','TRANSPORT_INCHARGE'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.transport.index') }}"><b>Transport & GPS</b><span>Vehicles, routes, trips, GPS and student boarding</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.hostel.index') }}"><b>Hostel & boarding</b><span>Resident lifecycle, roll call, outpasses, mess, laundry and maintenance</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','HR','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.biometric.index') }}"><b>Biometric devices</b><span>Institution device registry and employee mappings</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.security.index') }}"><b>Campus security</b><span>Visitor records, gate passes and approvals</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','MARKETING'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.gallery.index') }}"><b>Events & gallery</b><span>School event photographs and campus activity archive</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.operations.index') }}"><b>Operations hub</b><span>Cross-campus workflows and operational records</span></a>
          @endif
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Communication & digital services</h3><p>Keep families, staff and websites connected</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.communication.index') }}"><b>Communications</b><span>Campaigns, templates, delivery and messaging budgets</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.website.index') }}"><b>Website CMS</b><span>Institution websites, media, navigation and publishing</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','HR','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.documents.index') }}"><b>Documents & records</b><span>Institution documents, versions and controlled downloads</span></a>
          @endif
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.support.index') }}"><b>Support desk</b><span>Tickets, replies and issue ownership</span></a>
          @endif
        </div>
      </div>
      <div class="tg-card" style="padding:18px">
        <div class="tg-section-head"><div><h3>Governance & intelligence</h3><p>Visibility, accountability and platform oversight</p></div></div>
        <div class="tg-module-grid">
          @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.reports.index') }}"><b>Reports & analytics</b><span>Operational reports and decision support</span></a>
          @endif
          @if($roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())
          <a class="tg-module" href="{{ route('tagore.reports.usage') }}"><b>Usage & sign-in analytics</b><span>Institution activity and account access patterns</span></a>
          @endif
          @if($globalOwner)
          <a class="tg-module" href="{{ route('tagore.platform.index') }}"><b>Platform services</b><span>Integrations, automation and platform controls</span></a>
          <a class="tg-module" href="{{ route('tagore.performance') }}"><b>Performance monitor</b><span>Application performance and runtime signals</span></a>
          <a class="tg-module" href="{{ route('tagore.admin') }}"><b>Group administration</b><span>Institutions, users, roles and access assignments</span></a>
          <a class="tg-module" href="{{ route('tagore.academic.structure') }}"><b>Academic setup</b><span>Academic years, streams and sections</span></a>
          @endif
        </div>
      </div>
    </div>
    </details>
  </section>
  @endif

  @if(!$roles->contains('STUDENT'))
  <section class="tg-section tg-two">
    <div class="tg-card" style="padding:18px">
      <div class="tg-section-head"><div><h2>Institutions</h2><p>Your Tagore Group operating units</p></div></div>
      @if($institutions->isEmpty())
        <div class="tg-empty"><strong>No institutions linked</strong><span>Run the initial setup to connect your school data.</span></div>
      @else
        <div class="tg-list">@foreach($institutions->take(6) as $institution)<div class="tg-list-item"><div><div class="tg-list-title">{{ $institution->display_name }}</div><div class="tg-list-meta">{{ $institution->code }} · {{ $institution->school_name }}</div></div><span class="tg-status success">Active</span></div>@endforeach</div>
      @endif
    </div>
    @if(!$roles->contains('STUDENT'))
    <div class="tg-card" style="padding:18px">
      <div class="tg-section-head"><div><h2>Quick snapshot</h2><p>{{ $roles->contains('PARENT') ? 'Your family activity' : 'Operational signals' }}</p></div></div>
      <div class="tg-list">
        @if($roles->contains('PARENT'))
          <div class="tg-list-item"><div><div class="tg-list-title">Fee items</div><div class="tg-list-meta">{{ $stats['pending_fees'] }} items need payment or review</div></div><span class="tg-status {{ $stats['pending_fees'] ? 'warning' : 'success' }}">{{ $stats['pending_fees'] ? 'Review' : 'Clear' }}</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Feedback</div><div class="tg-list-meta">{{ $stats['open_feedback'] }} open requests</div></div><span class="tg-status {{ $stats['open_feedback'] ? 'warning' : 'success' }}">{{ $stats['open_feedback'] ? 'Waiting' : 'Clear' }}</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Family access</div><div class="tg-list-meta">{{ $stats['children'] }} linked children across {{ $stats['institutions'] }} schools</div></div><span class="tg-status success">Connected</span></div>
        @else
          <div class="tg-list-item"><div><div class="tg-list-title">Admissions pipeline</div><div class="tg-list-meta">{{ $erp['pending_leads'] }} leads need follow-up</div></div><span class="tg-status {{ $erp['pending_leads'] ? 'warning' : 'success' }}">{{ $erp['pending_leads'] ? 'Action' : 'Clear' }}</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Fee collection</div><div class="tg-list-meta">₹{{ number_format($erp['fee_collected'],0) }} collected</div></div><span class="tg-status success">Tracked</span></div>
          <div class="tg-list-item"><div><div class="tg-list-title">Staff requests</div><div class="tg-list-meta">{{ $erp['pending_leave'] }} pending leave requests</div></div><span class="tg-status {{ $erp['pending_leave'] ? 'warning' : 'success' }}">{{ $erp['pending_leave'] ? 'Review' : 'Clear' }}</span></div>
        @endif
      </div>
    </div>
    @endif
  </section>
  @endif
<section class="tg-section" aria-label="Additional campus workflows">
  <details class="tg-card tg-details" style="padding:18px">
    <summary><span>More campus shortcuts</span><span class="tg-list-meta">Meetings, knowledge and attendance tools</span></summary>
  <div class="tg-module-grid" style="margin-top:14px">
    @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','PARENT'])->isNotEmpty())
    <a class="tg-module" href="{{ route('tagore.meetings.index') }}"><b>Parent–teacher meetings</b><span>Schedule conferences, book family slots and record meeting outcomes</span></a>
    @endif
    @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS','PARENT','STUDENT'])->isNotEmpty())
    <a class="tg-module" href="{{ route('tagore.knowledge.index') }}"><b>Knowledge assistant</b><span>Search approved institution guidance with role-filtered citations</span></a>
    @endif
    @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','PARENT','STUDENT'])->isNotEmpty())
    <a class="tg-module" href="{{ route('tagore.attendance.qr.index') }}"><b>Attendance pass & scanner</b><span>Issue a single-use pass and verify attendance at the school desk</span></a>
    @endif
  </div>
  </details>
</section>
</main>
</div>
<nav class="tg-mobile-nav">
<a href="{{ route('tagore.dashboard') }}"><b>⌂</b>Home</a>
@if($roles->contains('PARENT'))
<a href="{{ route('tagore.parent.dashboard') }}"><b>●</b>Children</a>
<a href="{{ route('tagore.fees.wallet') }}"><b>₹</b>Fees</a>
<a href="{{ route('tagore.diary.index') }}"><b>▤</b>Diary</a>
@elseif($roles->contains('STUDENT'))
<a href="{{ url('/student/dashboard') }}"><b>▦</b>Portal</a>
@endif
@if($roles->contains('FEE_EDITOR'))<a href="{{ route('tagore.fees.editor') }}"><b>₹</b>Fee editor</a>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','CASHIER','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty())<a href="{{ route('tagore.admissions.index') }}"><b>↗</b>Admissions</a>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS'])->isNotEmpty())<a href="{{ route('tagore.tasks.index') }}"><b>✓</b>Tasks</a>@endif
@if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR'])->isNotEmpty())<a href="{{ route('tagore.communication.index') }}"><b>✉</b>Messages</a>@endif
@if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR','ACCOUNTS'])->isNotEmpty())<a href="{{ route('tagore.reports.index') }}"><b>▥</b>Reports</a>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TRANSPORT','TRANSPORT_INCHARGE','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER'])->isNotEmpty())<a href="{{ route('tagore.operations.index') }}"><b>⋮</b>Operations</a>@endif
</nav>
</div>
<script>
(() => {
  const input = document.getElementById('tg-dashboard-search');
  const status = document.getElementById('tg-search-status');
  if (!input) return;

  const searchable = Array.from(document.querySelectorAll(
    '.tg-module, .tg-list-item, .tg-kpi, .tg-side-link'
  ));
  const groups = Array.from(document.querySelectorAll(
    '.tg-list, .tg-module-grid, .tg-grid, .tg-sidebar, .tg-section, .tg-two, .tg-three'
  ));
  const update = () => {
    const query = input.value.trim().toLocaleLowerCase();
    let matches = 0;

    searchable.forEach(item => {
      const matched = !query || (item.textContent || '').toLocaleLowerCase().includes(query);
      item.hidden = !matched;
      if (matched) {
        // Inline important display avoids legacy component CSS overriding the native hidden attribute.
        item.style.removeProperty('display');
      } else {
        item.style.setProperty('display', 'none', 'important');
      }
      if (matched && query) {
        matches++;
        // A result inside a compacted dashboard panel must become visible.
        // Only reopen panels that this filter itself closed; preserve panels
        // the user had already opened manually.
        let ancestor = item.parentElement;
        while (ancestor) {
          if (ancestor.tagName === 'DETAILS' && !ancestor.open) {
            ancestor.dataset.searchOpenedByFilter = '1';
            ancestor.open = true;
          }
          ancestor = ancestor.parentElement;
        }
      }
    });

    if (!query) {
      document.querySelectorAll('details[data-search-opened-by-filter="1"]').forEach(details => {
        details.open = false;
        delete details.dataset.searchOpenedByFilter;
      });
    }

    groups.forEach(group => {
      const items = Array.from(group.querySelectorAll('.tg-module, .tg-list-item, .tg-kpi, .tg-side-link'));
      const empty = query.length > 0 && items.length > 0 && items.every(item => item.hidden);
      group.dataset.searchEmpty = String(empty);
    });

    if (status) {
      status.hidden = !query;
      status.textContent = !query
        ? ''
        : matches
          ? matches + (matches === 1 ? ' matching item' : ' matching items') + ' · press Esc to clear'
          : 'No matching modules or items. Try a different search.';
      status.classList.toggle('is-empty', !!query && matches === 0);
    }
  };

  input.addEventListener('input', update);
  input.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      input.value = '';
      update();
      input.blur();
    }
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key === '/') {
      event.preventDefault();
      input.focus();
      input.select();
    }
  });
  update();
})();
</script>
</body></html>
