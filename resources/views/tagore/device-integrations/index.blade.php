@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') }}">
<style>
.di{width:100%;max-width:1400px;margin:auto;padding:20px;box-sizing:border-box;min-width:0}.di-card{box-sizing:border-box;min-width:0;max-width:100%}.di pre{white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;max-width:100%;margin:8px 0}.di code{overflow-wrap:anywhere;word-break:break-word}.di-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.di-card{background:var(--tg-surface,#fff);border:1px solid var(--tg-line,#e5e7eb);border-radius:14px;padding:16px;min-width:0}.di-card h2{font-size:18px;margin:0 0 6px}.di-card p{font-size:12px;color:var(--tg-muted);margin:0 0 12px}.di-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.di-field{display:flex;flex-direction:column;gap:4px;font-size:11px;color:var(--tg-muted)}.di-field input,.di-field select{width:100%}.di-wide{grid-column:1/-1}.di-scroll{overflow:auto}.di-table{width:100%;border-collapse:collapse;font-size:11px}.di-table th,.di-table td{padding:8px;border-bottom:1px solid var(--tg-line,#e5e7eb);text-align:left;vertical-align:top}.di-table th{font-size:10px;color:var(--tg-muted);text-transform:uppercase}.di-secret{background:var(--tg-soft,#eff6ff);padding:12px;border-radius:10px;overflow-wrap:anywhere}.di-secret code{font-size:12px}.di-section{margin-top:16px}.di-actions{display:flex;gap:6px;flex-wrap:wrap}@media(max-width:760px){.di{padding:10px}.di-grid,.di-form{grid-template-columns:1fr}.di-table{min-width:620px}}
</style>
<div class="tg-app"><div class="di">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Device integrations</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
@if(session('device_secret'))
<div class="di-card di-section"><h2>Copy this device secret now</h2><p>It is displayed only once. Store it in the device gateway's secure configuration. The database stores an encrypted copy and a one-way fingerprint, not plaintext.</p><div class="di-secret"><strong>Device:</strong> {{ session('device_code') }}<br><strong>Signing secret:</strong><br><code>{{ session('device_secret') }}</code></div></div>
@endif
<section class="tg-hero"><span class="tg-eyebrow">Authenticated device ingestion</span><h1>Biometric & vehicle devices</h1><p>HMAC-signed requests, five-minute replay window, per-device idempotency, institution-scoped vehicle mapping and a review queue for employee punches.</p></section>
@if($roles->contains('OWNER'))
<section class="di-card di-section"><h2>Register device</h2><p>Use a stable device code. For biometric clocks, send canonical punch events; for GPS trackers, use the vehicle registration number as the vehicle_code.</p>
<form class="di-form" method="POST" action="{{ route('tagore.device-integrations.store') }}">@csrf
<label class="di-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="di-field">Device code<input name="device_code" maxlength="80" pattern="[A-Za-z0-9._-]+" required placeholder="TPS-BIO-01"></label>
<label class="di-field">Device name<input name="device_name" maxlength="160" required placeholder="Main gate biometric clock"></label>
<label class="di-field">Device type<select name="device_type"><option value="biometric">Biometric clock</option><option value="vehicle_gps">Vehicle GPS</option></select></label>
<div class="di-wide"><button class="tg-btn primary" type="submit">Register & generate secret</button></div></form></section>
@endif

<section class="di-card di-section"><h2>Registered devices</h2><div class="di-scroll"><table class="di-table"><thead><tr><th>Institution</th><th>Device</th><th>Type</th><th>Status</th><th>Last seen</th><th>Controls</th></tr></thead><tbody>
@forelse($devices as $d)<tr><td>{{ $d->institution_id }}</td><td><strong>{{ $d->device_name }}</strong><br>{{ $d->device_code }}</td><td>{{ strtoupper($d->device_type) }}</td><td>{{ strtoupper($d->status) }}</td><td>{{ $d->last_seen_at ?: 'Never' }}</td><td>@if($roles->contains('OWNER') && $d->status==='active')<div class="di-actions"><form method="POST" action="{{ route('tagore.device-integrations.rotate-secret',$d->id) }}">@csrf<button class="tg-btn">Rotate secret</button></form><form method="POST" action="{{ route('tagore.device-integrations.revoke',$d->id) }}">@csrf @method('PATCH')<button class="tg-btn">Revoke</button></form></div>@endif</td></tr>@empty<tr><td colspan="6">No devices registered.</td></tr>@endforelse
</tbody></table></div></section>

<section class="di-card di-section"><h2>Biometric punch reconciliation</h2><p>Incoming punches remain pending until HR/Owner maps the device employee code to an active user in the same institution. This is source-event reconciliation, not a claim that the clock's proprietary protocol is validated.</p>
<div class="di-scroll"><table class="di-table"><thead><tr><th>Institution</th><th>Device</th><th>Employee code</th><th>Punch time</th><th>Direction</th><th>Status / action</th></tr></thead><tbody>
@forelse($punches as $p)<tr><td>{{ $p->institution_name }}</td><td>{{ $p->device_name }}</td><td>{{ $p->employee_code }}</td><td>{{ $p->punched_at }}</td><td>{{ strtoupper($p->direction) }}</td><td>{{ strtoupper($p->status) }} @if($p->status==='pending' && $roles->intersect(['OWNER','HR'])->isNotEmpty())<form method="POST" action="{{ route('tagore.device-integrations.punches.reconcile',$p->id) }}">@csrf @method('PATCH')<select name="user_id" required><option value="">Map to employee</option>@foreach($staff->where('institution_id',$p->institution_id) as $u)<option value="{{ $u->id }}">{{ $u->name }} #{{ $u->id }}</option>@endforeach</select><input name="note" maxlength="500" placeholder="Review note"><button class="tg-btn">Reconcile</button></form><form method="POST" action="{{ route('tagore.device-integrations.punches.ignore',$p->id) }}">@csrf @method('PATCH')<input name="note" required maxlength="500" placeholder="Reason for ignoring"><button class="tg-btn">Ignore</button></form>@elseif($p->mapped_user_name){{ $p->mapped_user_name }}@endif</td></tr>@empty<tr><td colspan="6">No biometric events received.</td></tr>@endforelse
</tbody></table></div></section>

<section class="di-card di-section"><h2>Process reconciled staff attendance</h2>
<p>Convert mapped punches into one employee/day record. First IN and last OUT punches are paired; unknown-direction events are inferred only as earliest/latest and remain marked in the source ledger. HR must approve the daily result before payroll can use it.</p>
@if($roles->intersect(['OWNER','HR'])->isNotEmpty())
<form class="di-form" method="POST" action="{{ route('tagore.device-integrations.attendance.prepare') }}">@csrf
<label class="di-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="di-field">Attendance date<input type="date" name="attendance_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
<div class="di-wide"><button class="tg-btn" type="submit">Prepare staff roster (default absent)</button></div></form>
<p class="muted">Roster preparation is idempotent. It creates pending absent records for active staff with no punches; reconciled biometric events update unapproved records. HR must approve each day before payroll uses it.</p>
<form class="di-form" method="POST" action="{{ route('tagore.device-integrations.attendance.process') }}">@csrf
<label class="di-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="di-field">Attendance date<input type="date" name="attendance_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
<div class="di-wide"><button class="tg-btn primary" type="submit">Process reconciled punches</button></div></form>
@endif
<div class="di-scroll"><table class="di-table"><thead><tr><th>Institution</th><th>Employee</th><th>Date</th><th>Check-in</th><th>Check-out</th><th>Work minutes</th><th>Status / approval</th></tr></thead><tbody>
<?php if ($employeeAttendance->isNotEmpty()): foreach ($employeeAttendance as $a): ?>
<tr><td>{{ $a->institution_name }}</td><td>{{ $a->employee_name }}</td><td>{{ $a->attendance_date }}</td><td>{{ $a->check_in_at ?: '—' }}</td><td>{{ $a->check_out_at ?: '—' }}</td><td>{{ $a->work_minutes }}</td><td>{{ strtoupper($a->status) }}
<?php if ($a->approved_at): ?><br>Approved {{ $a->approved_at }}<?php elseif ($roles->intersect(['OWNER','HR'])->isNotEmpty()): ?>
<form method="POST" action="{{ route('tagore.device-integrations.attendance.approve',$a->id) }}">@csrf @method('PATCH')<select name="decision"><option value="present">Present</option><option value="half_day">Half day</option><option value="absent">Absent</option><option value="leave">Leave</option></select><input name="remarks" maxlength="1000" placeholder="HR approval note"><button class="tg-btn">Approve for payroll</button></form>
<?php else: ?><br>Awaiting HR approval<?php endif; ?></td></tr>
<?php endforeach; else: ?>
<tr><td colspan="7">No staff attendance has been processed yet.</td></tr>
<?php endif; ?>
</tbody></table></div>
</section>

<section class="di-card di-section"><h2>Recent vehicle locations</h2><p>GPS events are stored only when the registration number maps to an active vehicle in the device's institution.</p>
<div class="di-scroll"><table class="di-table"><thead><tr><th>Vehicle</th><th>Device</th><th>Observed</th><th>Latitude</th><th>Longitude</th><th>Speed</th></tr></thead><tbody>@forelse($locations as $l)<tr><td>{{ $l->registration_no }}</td><td>{{ $l->device_name }}</td><td>{{ $l->observed_at }}</td><td>{{ $l->latitude }}</td><td>{{ $l->longitude }}</td><td>{{ $l->speed_kph ?? '—' }} km/h</td></tr>@empty<tr><td colspan="6">No GPS locations received.</td></tr>@endforelse</tbody></table></div></section>

<section class="di-card di-section"><h2>Gateway signing contract</h2><p>Endpoint: <code>{{ url('/api/v1/tagore/devices/{deviceCode}/events') }}</code></p>
<ol><li>Serialize the canonical JSON body once and send those exact bytes.</li><li>Set X-Tagore-Timestamp to the current Unix timestamp in seconds.</li><li>Set Idempotency-Key to a unique event ID (max 128 characters).</li><li>Set X-Tagore-Signature to lowercase hex HMAC-SHA256 of timestamp + a dot + the raw body, using the device secret.</li><li>Requests older than five minutes or with invalid signatures are rejected. A repeated key with the same payload is safely acknowledged; the same key with a different payload returns HTTP 409.</li></ol>
<p><strong>Biometric JSON fields:</strong> employee_code, punched_at (ISO-8601), direction (in/out/unknown).</p>
<p><strong>GPS JSON fields:</strong> vehicle_code (registration number), latitude, longitude, observed_at (ISO-8601), optional speed_kph.</p>
<pre><code>signature = HMAC_SHA256(unix_timestamp + "." + raw_json_body, device_secret)</code></pre>
</section>
</div></div>
@endsection
