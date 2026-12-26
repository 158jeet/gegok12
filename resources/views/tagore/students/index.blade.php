<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Student Directory · Tagore ERP</title>
<link rel="icon" type="image/webp" href="{{ asset('uploads/tgi-logo.webp') }}">
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261220-student-directory1' }}">
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}">
<style>
.tg-students-filter{display:grid;grid-template-columns:minmax(220px,1.5fr) minmax(180px,1fr) minmax(180px,1fr) auto;gap:10px;align-items:end;padding:14px}
.tg-students-filter label{display:grid;gap:5px;color:var(--tg-muted);font-size:12px;font-weight:600}
.tg-students-filter input,.tg-students-filter select{width:100%;min-width:0;max-width:100%;box-sizing:border-box}
.tg-students-table{min-width:1050px;width:100%;table-layout:fixed}
.tg-students-table td{vertical-align:middle}
.tg-students-table th:nth-child(1),.tg-students-table td:nth-child(1){width:190px}
.tg-students-table th:nth-child(2),.tg-students-table td:nth-child(2){width:120px}
.tg-students-table th:nth-child(3),.tg-students-table td:nth-child(3){width:130px}
.tg-students-table th:nth-child(4),.tg-students-table td:nth-child(4){width:175px}
.tg-students-table th:nth-child(5),.tg-students-table td:nth-child(5){width:55px}
.tg-students-table th:nth-child(6),.tg-students-table td:nth-child(6){width:130px}
.tg-students-table th:nth-child(7),.tg-students-table td:nth-child(7){width:120px}
.tg-students-table th:last-child,.tg-students-table td:last-child{width:130px;white-space:nowrap}
.tg-students-table td:nth-child(2),.tg-students-table td:nth-child(3){white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tg-student-name{font-weight:750;color:var(--tg-ink);max-width:180px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.tg-student-sub{font-size:11px;color:var(--tg-muted);margin-top:3px;max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tg-students-table td:last-child .tg-btn{min-width:112px;display:inline-flex;justify-content:center;white-space:nowrap;padding-left:8px;padding-right:8px}
.tg-student-actions{display:flex;gap:6px;flex-wrap:wrap}
@media(max-width:900px){.tg-students-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.tg-students-filter .tg-filter-actions{grid-column:1/-1}}
@media(max-width:560px){.tg-students-filter{grid-template-columns:1fr}.tg-students-filter .tg-filter-actions{grid-column:auto}}
</style>
</head>
<body class="tg-app">
<div class="tg-shell">
<header class="tg-topbar">
  <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Student directory</span></div></a>
  <div class="tg-top-actions"><div class="tg-user"><div class="tg-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'T',0,1)) }}</div><span>{{ auth()->user()->name ?? 'User' }}</span></div><a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">Dashboard</a><form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button class="tg-btn" type="submit" aria-label="Log out of Tagore ERP">Logout</button></form></div>
</header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="tg-alert" role="status">{{ session('warning') }}</div>@endif
<div class="tg-layout">
@include('tagore.partials.workspace-sidebar')
<main class="tg-main">
  <section class="tg-hero">
    <h1>Student directory</h1>
    <p>A single, searchable roster for students in your authorised institutions and assigned classes. Open a student record for fees, attendance, results, documents and school activity.</p>
    <div class="tg-hero-actions">
      @if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<a class="tg-btn primary" href="{{ route('tagore.admissions.index') }}">New admission ↗</a>@endif
      @if($roles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())<a class="tg-btn" href="{{ route('tagore.student-import.index') }}">Import students ↗</a>@endif
    </div>
  </section>

  <section class="tg-grid" aria-label="Student directory summary">
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Students in scope</span><span class="tg-kpi-icon">●</span></div><div class="tg-kpi-value">{{ number_format($summary['students']) }}</div><div class="tg-kpi-meta">Matching your current filters</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Students with dues</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">{{ number_format($summary['with_dues']) }}</div><div class="tg-kpi-meta">Outstanding fee obligations</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Total assigned</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">₹{{ number_format($summary['assigned'],0) }}</div><div class="tg-kpi-meta">Published fee obligations</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Outstanding balance</span><span class="tg-kpi-icon">!</span></div><div class="tg-kpi-value">₹{{ number_format($summary['outstanding'],0) }}</div><div class="tg-kpi-meta">Across the filtered student roster</div></div>
  </section>

  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Find a student</h2><p>Search by student name, admission number, phone or email. Filters remain inside your permitted institution scope.</p></div><span class="tg-status">{{ $students->total() }} records</span></div>
    <form class="tg-card tg-students-filter" method="GET" action="{{ route('tagore.students.index') }}">
      <label>Search students<input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, admission no., phone or email"></label>
      <label>Institution<select name="institution_id"><option value="">All permitted institutions</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected((string)$filters['institution_id']===(string)$institution->id)>{{ $institution->display_name }}</option>@endforeach</select></label>
      <label>Class / section<select name="class_id"><option value="">All assigned classes</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected((string)$filters['class_id']===(string)$class->id)>{{ $class->class_name }}{{ $class->section_name ? ' · '.$class->section_name : '' }}</option>@endforeach</select></label>
      <div class="tg-filter-actions" style="display:flex;gap:7px;flex-wrap:wrap"><button class="tg-btn primary" type="submit">Apply filters</button><a class="tg-btn" href="{{ route('tagore.students.index') }}">Clear</a></div>
    </form>
  </section>

  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Students</h2><p>Open the student profile to review the complete school journey and permitted records.</p></div></div>
    <div class="tg-card" style="padding:14px">
      <div class="tg-table-wrap">
        <table class="tg-table tg-students-table">
          <thead><tr><th>Student</th><th>Class / section</th><th>Institution</th><th>Parent / guardian</th><th>Siblings</th><th>Total assigned</th><th>Total due</th><th>Profile</th></tr></thead>
          <tbody>
          @forelse($students as $student)
            <tr>
              <td><div class="tg-student-name">{{ $student->name }}</div><div class="tg-student-sub">{{ $student->registration_number ?: 'No admission number' }} · #{{ $student->id }}</div><div class="tg-student-sub">{{ $student->mobile_no ?: 'No phone recorded' }}{{ $student->email ? ' · '.$student->email : '' }}</div></td>
              <td>{{ $student->class_name ?: 'Not mapped' }}{{ $student->section_name ? ' · '.$student->section_name : '' }}<div class="tg-student-sub">Roll {{ $student->roll_number ?: '—' }}</div></td>
              <td>{{ $student->institution }}</td>
              <td><div class="tg-student-name">{{ $student->parent_name ?: 'Not linked' }}</div><div class="tg-student-sub">{{ $student->parent_phone ?: 'No guardian phone' }} · {{ number_format((int)($student->parent_count ?? 0)) }} linked</div></td>
              <td>{{ number_format((int)($student->siblings_count ?? 0)) }}</td>
              <td>₹{{ number_format((float)($student->assigned ?? 0),2) }}<div class="tg-student-sub">Paid ₹{{ number_format((float)($student->paid ?? 0),2) }}</div></td>
              <td><strong>₹{{ number_format((float)($student->outstanding ?? 0),2) }}</strong></td>
              <td><a class="tg-btn primary" href="{{ route('tagore.child',$student->id) }}">Open profile ↗</a></td>
            </tr>
          @empty
            <tr><td colspan="8"><div class="tg-empty"><strong>No students match these filters</strong><span>Clear the filters or check that students are active and mapped to an institution or assigned class.</span></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      <div style="margin-top:14px">{{ $students->links() }}</div>
    </div>
  </section>
</main>
</div>
</div>
</body>
</html>
