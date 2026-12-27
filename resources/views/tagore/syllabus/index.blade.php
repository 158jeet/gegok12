@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar">
  <div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Academic control centre</span></div></div>
  <div class="tg-actions">@if(!$roles->contains('BRANCH_ADMIN'))<a class="tg-btn" href="{{ route('tagore.learning.index') }}">Learning workspace</a>@endif<a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></div>
</header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
<section class="tg-hero">
  <div><span class="tg-eyebrow">Academics / Syllabus</span><h1>Syllabus coverage & completion</h1><p>Plan subject units, record teaching progress, and require independent academic approval before coverage is marked complete.</p></div>
</section>
<section class="tg-grid">
  <div class="tg-card"><span class="tg-eyebrow">Planned units</span><h2>{{ number_format($units->count()) }}</h2></div>
  <div class="tg-card"><span class="tg-eyebrow">In progress</span><h2>{{ number_format($units->filter(fn($u) => in_array($u->coverage_status, ['in_progress','submitted'], true))->count()) }}</h2></div>
  <div class="tg-card"><span class="tg-eyebrow">Approved</span><h2>{{ number_format($units->where('coverage_status', 'approved')->count()) }}</h2></div>
</section>
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
<section class="tg-card">
  <h2>Plan a syllabus unit</h2>
  <form class="tg-form" method="POST" action="{{ route('tagore.syllabus.units.store') }}">
    @csrf
    <div class="tg-grid">
      <label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
      <label class="tg-field"><span>Class / section</span><select name="standard_link_id" required>@foreach($classes as $class)<option value="{{ $class->id }}">{{ $class->institution_name }} — {{ $class->standard_name }} / {{ $class->section_name }}</option>@endforeach</select></label>
      <label class="tg-field"><span>Subject</span><select name="subject_id" required>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select></label>
      <label class="tg-field"><span>Unit code</span><input name="unit_code" maxlength="60" placeholder="e.g. MATH-04"></label>
      <label class="tg-field"><span>Unit / chapter title</span><input name="title" maxlength="190" required></label>
      <label class="tg-field"><span>Sequence</span><input name="sequence_no" type="number" min="1" max="1000" value="1" required></label>
      <label class="tg-field"><span>Planned teaching sessions</span><input name="planned_sessions" type="number" min="1" max="1000" value="5" required></label>
    </div>
    <button class="tg-btn primary" type="submit">Add syllabus unit</button>
  </form>
</section>
@endif
<section class="tg-card">
  <h2>Coverage register</h2>
  <div class="tg-table-wrap"><table>
    <thead><tr><th>Institution / class</th><th>Subject / unit</th><th>Sessions</th><th>Coverage</th><th>Status</th><th>Update</th><th>Approval</th></tr></thead>
    <tbody>
    @forelse($units as $unit)
      @php($completed = (int) ($unit->completed_sessions ?? 0))
      @php($planned = max(1, (int) $unit->planned_sessions))
      @php($percent = min(100, round(($completed / $planned) * 100)))
      <tr>
        <td><strong>{{ $unit->institution_name }}</strong><br>{{ $unit->standard_name }} / {{ $unit->section_name }}</td>
        <td><strong>{{ $unit->subject_name }}</strong><br>{{ $unit->unit_code ? $unit->unit_code.' — ' : '' }}{{ $unit->title }}</td>
        <td>{{ $completed }} / {{ $planned }}</td>
        <td><div style="min-width:100px;background:#edf1f5;border-radius:20px;height:8px;overflow:hidden"><div style="width:{{ $percent }}%;background:#237b68;height:8px"></div></div><small>{{ $percent }}%</small></td>
        <td><span class="tg-pill">{{ ucfirst(str_replace('_',' ', $unit->coverage_status ?? 'planned')) }}</span></td>
        <td>
          <form method="POST" action="{{ route('tagore.syllabus.units.coverage', $unit->id) }}" class="tg-form">
            @csrf @method('PATCH')
            <input name="completed_sessions" type="number" min="0" max="{{ $planned }}" value="{{ $completed }}" required style="width:90px">
            <input name="notes" maxlength="4000" value="{{ $unit->notes }}" placeholder="Teaching notes" style="width:150px">
            <button class="tg-btn" type="submit">Save</button>
          </form>
        </td>
        <td>
          @if($unit->coverage_status === 'submitted' && $roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
            <form method="POST" action="{{ route('tagore.syllabus.units.approve', $unit->id) }}">@csrf @method('PATCH')<button class="tg-btn primary" type="submit">Approve</button></form>
          @elseif($unit->coverage_status === 'approved')
            <span class="tg-pill">Approved {{ $unit->approved_at ? date('d M Y', strtotime($unit->approved_at)) : '' }}</span>
          @else
            <small>Full coverage required</small>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="7">No syllabus units have been planned for the institutions in your active role scope.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</section>
</div></div>
@endsection
