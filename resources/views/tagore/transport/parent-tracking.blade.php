@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261217-parent-transport1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family transport</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.transport') }}">Refresh location</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Family services</span><h1>Transport tracking</h1><p>View the transport route assigned to your linked children, the latest trip status and the most recent GPS signal reported by the vehicle.</p></div></section>
  @if($assignments->isEmpty())
    <section class="tg-card"><div class="tg-empty"><strong>No active transport assignment found</strong><span>When a linked child is assigned to a school transport route, the route and trip status will appear here.</span></div></section>
  @else
    <div class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
      @foreach($assignments as $assignment)
        @php $stops = json_decode($assignment->stops_json ?: '[]', true) ?: []; @endphp
        <section class="tg-card">
          <div class="tg-section-head"><div><span class="tg-eyebrow">{{ $assignment->institution_name }}</span><h2>{{ $assignment->student_name }}</h2><p>{{ $assignment->route_name }} · {{ $assignment->route_code ?: 'Route' }}</p></div>
            @if($assignment->trip && $assignment->trip->status === 'active')<span class="tg-status success">Trip active</span>@else<span class="tg-status">{{ $assignment->trip ? ucfirst($assignment->trip->status) : 'No live trip' }}</span>@endif
          </div>
          <div class="tg-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));gap:10px">
            <div class="tg-card"><span class="tg-eyebrow">Vehicle</span><strong>{{ $assignment->trip->registration_no ?? 'Not dispatched' }}</strong><small>{{ $assignment->trip->vehicle_type ?? 'Vehicle pending' }}</small></div>
            <div class="tg-card"><span class="tg-eyebrow">Driver</span><strong>{{ $assignment->trip->driver_name ?? 'Not assigned' }}</strong><small>{{ $assignment->estimated_minutes ? $assignment->estimated_minutes . ' min estimated' : 'Schedule not set' }}</small></div>
          </div>
          @if($assignment->trip)
            <p><strong>Trip started:</strong> {{ $assignment->trip->started_at ? \Carbon\Carbon::parse($assignment->trip->started_at)->format('d M Y, h:i A') : 'Not recorded' }}</p>
          @endif
          <div class="tg-card">
            <h3>Latest vehicle location</h3>
            @if($assignment->gps)
              <p><strong>{{ number_format((float)$assignment->gps->latitude,6) }}, {{ number_format((float)$assignment->gps->longitude,6) }}</strong></p>
              <p>Updated {{ \Carbon\Carbon::parse($assignment->gps->recorded_at)->format('d M Y, h:i:s A') }}@if($assignment->gps->speed_kmh !== null) · {{ number_format((float)$assignment->gps->speed_kmh,1) }} km/h @endif</p>
              <a class="tg-btn" href="https://www.google.com/maps?q={{ $assignment->gps->latitude }},{{ $assignment->gps->longitude }}" target="_blank" rel="noopener">Open location on map</a>
            @else
              <div class="tg-empty"><strong>No GPS signal received yet</strong><span>The page will show the latest location after the transport device or driver app sends a GPS ping.</span></div>
            @endif
          </div>
          <div class="tg-card">
            <h3>Boarding status</h3>
            @if($assignment->boarding)
              <strong>{{ ucfirst($assignment->boarding->event_type) }}</strong>
              <p>Recorded {{ \Carbon\Carbon::parse($assignment->boarding->recorded_at)->format('d M Y, h:i A') }} · {{ ucfirst($assignment->boarding->method) }}</p>
            @else
              <p>No boarding or deboarding scan has been recorded for this trip.</p>
            @endif
          </div>
          @if($stops)
            <div><h3>Assigned route stops</h3><ol>@foreach($stops as $stop)<li>{{ is_array($stop) ? ($stop['name'] ?? 'Stop') : $stop }}</li>@endforeach</ol></div>
          @endif
        </section>
      @endforeach
    </div>
  @endif
</div></div>
@endsection
