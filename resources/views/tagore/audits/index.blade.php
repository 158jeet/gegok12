@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261207-audit-centre-evidence' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Operational assurance</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><span class="tg-eyebrow">Owner / institution leadership</span><h1>Operational audit & alerts</h1><p>Review overdue and failed controls, inspect submitted evidence, acknowledge ownership, and assign follow-up to an active institution role. All actions are recorded in event history.</p></section>
<section class="tg-grid" aria-label="Alert summary">
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Open alerts</div><div class="tg-kpi-value">{{ $alerts->where('status','open')->count() }}</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Acknowledged</div><div class="tg-kpi-value">{{ $alerts->where('status','acknowledged')->count() }}</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Pending audits</div><div class="tg-kpi-value">{{ $instances->whereIn('status',['pending','overdue'])->count() }}</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Awaiting verification</div><div class="tg-kpi-value">{{ $instances->whereIn('status',['submitted','submitted_late'])->count() }}</div></div>
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Alerts requiring action</h2><p>Audit alerts are resolved automatically only after independent verification succeeds.</p></div></div>
<div class="tg-table-wrap"><table class="table"><thead><tr><th>Institution</th><th>Alert</th><th>Severity</th><th>Status</th><th>Assigned to</th><th>Triggered</th><th>Actions</th></tr></thead><tbody>
@forelse($alerts as $alert)<tr><td>{{ $alert->institution_name ?? 'Group' }}</td><td><strong>{{ $alert->title }}</strong><div class="text-muted">{{ $alert->description }}</div></td><td>{{ strtoupper($alert->severity) }}</td><td>{{ strtoupper($alert->status) }}</td><td>{{ $alert->assignee_name ?? 'Unassigned' }}</td><td>{{ $alert->triggered_at }}</td><td><div class="d-flex flex-column" style="gap:8px">
@if($alert->status==='open')<form method="POST" action="{{ route('tagore.audits.alerts.acknowledge',$alert->id) }}">@csrf<button class="tg-btn primary" type="submit">Acknowledge</button></form>@endif
@if(in_array($alert->status,['open','acknowledged'],true))<form method="POST" action="{{ route('tagore.audits.alerts.assign',$alert->id) }}">@csrf @method('PATCH')
<select name="assignee_user_id" required aria-label="Assign alert"><option value="">Assign reviewer…</option>@foreach($assignableUsers->where('institution_id',$alert->institution_id) as $person)<option value="{{ $person->id }}" {{ (int)$alert->assigned_to===(int)$person->id?'selected':'' }}>{{ $person->name }} — {{ $person->role_code }}</option>@endforeach</select><button class="tg-btn" type="submit">Save assignment</button></form>@endif
</div></td></tr>
@empty<tr><td colspan="7">No alerts are currently recorded for your permitted institutions.</td></tr>@endforelse
</tbody></table></div></section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Audit work queue</h2><p>Submission and independent verification remain separate duties. Reused evidence hashes are flagged for human review.</p></div></div>
<div class="tg-table-wrap"><table class="table"><thead><tr><th>Institution</th><th>Audit</th><th>Role</th><th>Assignee</th><th>Due</th><th>Status</th><th>Evidence / independent review</th></tr></thead><tbody>
@forelse($instances as $instance)<tr><td>{{ $instance->institution_name }}</td><td>{{ $instance->template_code }} <small>#{{ $instance->id }}</small></td><td>{{ $instance->assigned_role_code }}</td><td>{{ $instance->assignee_name }}</td><td>{{ $instance->due_at }}</td><td>{{ strtoupper(str_replace('_',' ',$instance->status)) }}<div><small>Event chain: <strong>{{ ($integrity[$instance->id] ?? false) ? 'VALID' : 'FAILED / MISSING' }}</strong></small></div></td><td>
@foreach($evidence->where('instance_id',$instance->id) as $item)
<div class="mb-2">
<a href="{{ route('tagore.audits.evidence.download',$item->id) }}">{{ $item->original_name }}</a>
· {{ strtoupper(str_replace('_',' ',$item->review_status)) }} · {{ $item->control_key }}
@if(in_array($item->review_status,['unverified','possible_reuse'],true) && (int)$item->uploaded_by !== (int)auth()->id())
<form method="POST" action="{{ route('tagore.audits.evidence.review',$item->id) }}" class="d-flex flex-wrap align-items-center" style="gap:6px;margin-top:6px">
@csrf @method('PATCH')
<select name="decision" required aria-label="Evidence review decision"><option value="accepted">Accept after inspection</option><option value="rejected">Reject evidence</option></select>
<input name="review_notes" maxlength="2000" placeholder="Independent review notes" aria-label="Independent review notes">
<button class="tg-btn" type="submit">Review evidence</button>
</form>
@elseif($item->reviewed_at)
<small class="text-muted">Reviewed {{ $item->reviewed_at }} · {{ $item->review_notes }}</small>
@endif
</div>
@endforeach
@if(in_array($instance->status,['submitted','submitted_late'],true))
<form method="POST" action="{{ route('tagore.audits.instances.verify',$instance->id) }}">@csrf @method('PATCH')
<select name="passed" required aria-label="Verification result"><option value="1">Pass</option><option value="0">Fail</option></select>
<input name="notes" maxlength="2000" placeholder="Review notes" aria-label="Review notes">
<button class="tg-btn primary" type="submit">Record review</button></form>
@else — @endif
</td></tr>
@empty<tr><td colspan="7">No outstanding audit submissions.</td></tr>@endforelse
</tbody></table></div></section>
</div></div>
@endsection
