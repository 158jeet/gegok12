<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Driver Portal · Tagore ERP</title><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}"><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="tg-shell">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><div class="tg-logo">T</div><div><strong>Tagore ERP</strong><span>Driver workspace</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Transport operations</span><h1>Driver portal</h1><p>View only your assigned trips, record student boarding and share trip location from your mobile browser.</p></div></section>
<section class="tg-card" style="margin-top:16px"><h2>Your active driver assignments</h2><div class="tg-grid">
@foreach($drivers as $driver)
<article class="tg-module"><strong>{{ $driver->institution_name }}</strong><p>Licence: {{ $driver->license_no ?: 'Not recorded' }}</p><p>Expiry: {{ $driver->license_expiry ? date('d M Y', strtotime($driver->license_expiry)) : 'Not recorded' }}</p><span class="tg-status">{{ ucfirst($driver->status) }}</span></article>
@endforeach
</div></section>
<section class="tg-card" style="margin-top:16px"><h2>Assigned trips</h2>
@if($trips->isEmpty())<p class="muted">No trips have been assigned to your driver account yet. Contact the transport in-charge.</p>
@else<div class="tg-table-wrap"><table><thead><tr><th>Route</th><th>Vehicle</th><th>Status</th><th>Started</th><th>Trip workspace</th></tr></thead><tbody>
@foreach($trips as $trip)
<tr><td>{{ $trip->route_name }}</td><td>{{ $trip->registration_no }} · {{ $trip->vehicle_type }}</td><td>{{ ucfirst($trip->status) }}</td><td>{{ $trip->started_at ? date('d M Y, h:i A', strtotime($trip->started_at)) : 'Not started' }}</td><td><a class="tg-btn" href="{{ route('tagore.driver.trips.show', $trip->id) }}">Open trip</a></td></tr>
@endforeach
</tbody></table></div>@endif
</section>
</div></body></html>
