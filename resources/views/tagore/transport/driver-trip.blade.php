<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Trip {{ $trip->id }} · Driver Portal</title><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}"><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="tg-shell">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.driver.index') }}" style="text-decoration:none"><div class="tg-logo">T</div><div><strong>Driver portal</strong><span>Trip operations</span></div></a><a class="tg-btn" href="{{ route('tagore.driver.index') }}">My trips</a></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Assigned trip #{{ $trip->id }}</span><h1>{{ $trip->route_name }}</h1><p>{{ $trip->registration_no }} · {{ $trip->vehicle_type }} · {{ ucfirst($trip->status) }}</p></div></section>
<section class="tg-card" style="margin-top:16px"><div class="tg-grid">
<div class="tg-module"><span class="muted">Started</span><strong>{{ $trip->started_at ? date('d M Y, h:i A', strtotime($trip->started_at)) : 'Not started' }}</strong></div>
<div class="tg-module"><span class="muted">Ended</span><strong>{{ $trip->ended_at ? date('d M Y, h:i A', strtotime($trip->ended_at)) : '—' }}</strong></div>
<div class="tg-module"><span class="muted">Latest location</span><strong>{{ $lastGps ? number_format((float)$lastGps->latitude, 5).', '.number_format((float)$lastGps->longitude, 5) : 'Not shared' }}</strong><small>{{ $lastGps?->recorded_at ? date('d M Y, h:i A', strtotime($lastGps->recorded_at)) : '' }}</small></div>
</div>
@if($trip->status === 'planned')
<form method="POST" action="{{ route('tagore.driver.trips.start', $trip->id) }}" style="margin-top:16px">@csrf @method('PATCH')<button class="tg-btn primary" type="submit">Start trip</button></form>
@elseif($trip->status === 'active')
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px"><button class="tg-btn primary" type="button" id="share-location">Share current GPS location</button><span id="gps-status" class="muted" role="status" aria-live="polite">Location is shared only when you press the button.</span></div>
<form method="POST" action="{{ route('tagore.driver.trips.complete', $trip->id) }}" style="margin-top:16px" onsubmit="return confirm('Complete and close this trip?')">@csrf @method('PATCH')<button class="tg-btn danger" type="submit">Complete trip</button></form>
@endif
</section>
<section class="tg-card" style="margin-top:16px"><h2>Route stops</h2>
@php($stops = json_decode((string)$trip->stops_json, true) ?? [])
@if(is_array($stops) && count($stops))<ol>@foreach($stops as $stop)<li>{{ is_array($stop) ? ($stop['name'] ?? $stop['label'] ?? json_encode($stop)) : $stop }}</li>@endforeach</ol>@else<p class="muted">No route stops have been configured.</p>@endif
</section>
<section class="tg-card" style="margin-top:16px"><h2>Student boarding register</h2>
@if($students->isEmpty())<p class="muted">No active students are assigned to this route.</p>
@else<div class="tg-table-wrap"><table><thead><tr><th>Student</th><th>Admission no.</th><th>Boarding event</th></tr></thead><tbody>
@foreach($students as $student)
<tr><td>{{ $student->name }}</td><td>{{ $student->registration_number }}</td><td>
@if($trip->status === 'active')
<form method="POST" action="{{ route('tagore.driver.trips.boarding', $trip->id) }}" style="display:flex;gap:8px;flex-wrap:wrap">@csrf<input type="hidden" name="student_id" value="{{ $student->id }}"><select name="event_type"><option value="boarded">Boarded</option><option value="deboarded">Deboarded</option></select><button class="tg-btn" type="submit">Record</button></form>
@else<span class="muted">Trip not active</span>@endif
</td></tr>
@endforeach
</tbody></table></div>@endif
</section>
<section class="tg-card" style="margin-top:16px"><h2>Recent boarding events</h2>
@if($boardings->isEmpty())<p class="muted">No boarding events recorded.</p>
@else<div class="tg-table-wrap"><table><thead><tr><th>Time</th><th>Student</th><th>Event</th><th>Method</th></tr></thead><tbody>@foreach($boardings as $event)<tr><td>{{ date('d M, h:i A', strtotime($event->recorded_at)) }}</td><td>{{ $event->student_name }}</td><td>{{ ucfirst($event->event_type) }}</td><td>{{ $event->method }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
</div>
@if($trip->status === 'active')
<script>
(() => {
 const button = document.getElementById('share-location');
 const status = document.getElementById('gps-status');
 if (!button || !status) return;
 button.addEventListener('click', () => {
  if (!navigator.geolocation) { status.textContent = 'This device does not support browser geolocation.'; return; }
  button.disabled = true; status.textContent = 'Requesting device location…';
  navigator.geolocation.getCurrentPosition(async position => {
   try {
    const response = await fetch("{{ route('tagore.driver.trips.location', $trip->id) }}", {
     method: 'POST', headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
     body: JSON.stringify({latitude:position.coords.latitude,longitude:position.coords.longitude,accuracy_m:position.coords.accuracy,speed_kmh:position.coords.speed === null ? null : position.coords.speed * 3.6})
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'Location could not be recorded.');
    status.textContent = 'Location recorded at ' + new Date(result.recorded_at).toLocaleTimeString() + '.';
   } catch (error) { status.textContent = error.message || 'Location could not be recorded.'; }
   finally { button.disabled = false; }
  }, error => { status.textContent = error.message || 'Location permission was not granted.'; button.disabled = false; }, {enableHighAccuracy:true,timeout:15000,maximumAge:0});
 });
})();
</script>
@endif
</body></html>
