@extends('layouts.app')

@section('title', 'Usage analytics · Tagore ERP')

@section('base-content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <p class="text-uppercase small fw-semibold text-muted mb-1">Group / Institution leadership</p>
            <h1 class="h3 mb-1">Usage and login analytics</h1>
            <p class="text-muted mb-0">Institution activity, active users, sessions and communication delivery across the selected period.</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('tagore.reports.index') }}">Custom reports</a>
    </div>

    <div class="alert alert-info">Login history begins when this release is deployed; historical logins are not backfilled. Session identifiers are stored only as one-way hashes, never as raw IDs. Successful-session IP/browser metadata is retained for 180 days. Failed/lockout metadata is retained for 90 days, and login identifiers are stored only as one-way hashes. Group-wide activity is visible only to Owner/Accounts; Principals and Coordinators see only their assigned institutions.</div>

    <form method="GET" action="{{ route('tagore.reports.usage') }}" class="card shadow-sm mb-4">
        <div class="card-body row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label" for="usage-from">From</label><input class="form-control" type="date" id="usage-from" name="from" value="{{ $from }}" required></div>
            <div class="col-md-3"><label class="form-label" for="usage-to">To</label><input class="form-control" type="date" id="usage-to" name="to" value="{{ $to }}" required></div>
            <div class="col-md-4"><label class="form-label" for="usage-institution">Institution</label><select class="form-select" id="usage-institution" name="institution_id"><option value="">{{ $isGroupWide ? 'All institutions' : 'All assigned institutions' }}</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected($institutionId === (int) $institution->id)>{{ $institution->display_name }}</option>@endforeach</select></div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Apply filters</button></div>
        </div>
    </form>

    <div class="row g-3 mb-4">
        @foreach([
            ['Successful logins', (int) ($totals->logins ?? 0)],
            ['Unique users', (int) ($totals->active_users ?? 0)],
            ['Unique sessions', (int) ($totals->sessions ?? 0)],
            ['Failed sign-ins', (int) ($attemptTotals->failed ?? 0)],
            ['Lockouts', (int) ($attemptTotals->lockouts ?? 0)],
            ['Message attempts', (int) ($deliveryTotals->attempts ?? 0)],
            ['Messages sent', (int) ($deliveryTotals->sent ?? 0)],
            ['Messages failed', (int) ($deliveryTotals->failed ?? 0)],
        ] as [$label, $value])
            <div class="col-6 col-xl-2"><div class="card h-100 shadow-sm"><div class="card-body"><div class="small text-muted">{{ $label }}</div><div class="h3 mb-0 fw-semibold">{{ number_format($value) }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6"><div class="card h-100 shadow-sm"><div class="card-body"><div class="small text-muted">Attributed communication cost</div><div class="h3 mb-0">₹{{ number_format($communicationCost, 2) }}</div><div class="small text-muted">Successful deliveries with a configured rate card</div></div></div></div>
        <div class="col-md-6"><div class="card h-100 shadow-sm"><div class="card-body"><div class="small text-muted">Unrated deliveries</div><div class="h3 mb-0">{{ number_format($unratedCosts) }}</div><div class="small text-muted">Require a provider rate card before cost can be attributed</div></div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h2 class="h5 mb-0">Daily login trend</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th class="text-end">Logins</th><th class="text-end">Active users</th></tr></thead><tbody>
                    @forelse($daily as $day)<tr><td>{{ \Illuminate\Support\Carbon::parse($day->login_date)->format('d M Y') }}</td><td class="text-end">{{ number_format($day->logins) }}</td><td class="text-end">{{ number_format($day->active_users) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-4">No login activity in this period.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h2 class="h5 mb-0">Institution usage</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Institution</th><th class="text-end">Logins</th><th class="text-end">Users</th><th>Last login</th></tr></thead><tbody>
                    @forelse($institutionUsage as $usage)<tr><td>{{ $usage->institution_name }}</td><td class="text-end">{{ number_format($usage->logins) }}</td><td class="text-end">{{ number_format($usage->active_users) }}</td><td>{{ $usage->last_login ? \Illuminate\Support\Carbon::parse($usage->last_login)->format('d M, h:i A') : '—' }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">No institution activity.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h2 class="h5 mb-0">Most active users</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>User</th><th class="text-end">Logins</th><th>Last login</th></tr></thead><tbody>
                    @forelse($topUsers as $user)<tr><td><strong>{{ $user->name }}</strong><div class="small text-muted">{{ $user->email }}</div></td><td class="text-end">{{ number_format($user->logins) }}</td><td>{{ \Illuminate\Support\Carbon::parse($user->last_login)->format('d M, h:i A') }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-4">No user activity.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h2 class="h5 mb-0">Recent sign-ins</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>User</th><th>Institution</th><th>Signed in</th><th>Signed out</th></tr></thead><tbody>
                    @forelse($recent as $event)<tr><td><strong>{{ $event->name ?: 'Former user' }}</strong><div class="small text-muted">{{ $event->email }}</div></td><td>{{ $event->institution_name ?: 'Group-wide' }}</td><td>{{ \Illuminate\Support\Carbon::parse($event->login_at)->format('d M, h:i A') }}</td><td>{{ $event->logout_at ? \Illuminate\Support\Carbon::parse($event->logout_at)->format('d M, h:i A') : 'Session active / not closed' }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">No sign-ins recorded yet.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><h2 class="h5 mb-0">Recent failed sign-ins and lockouts</h2></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Account</th><th>Institution</th><th>Event</th><th>Time</th></tr></thead><tbody>
                    @forelse($recentAttempts as $attempt)<tr><td><strong>{{ $attempt->name ?: 'Unknown account' }}</strong>@if($attempt->email)<div class="small text-muted">{{ $attempt->email }}</div>@endif</td><td>{{ $attempt->institution_name ?: 'Unattributed / group-wide' }}</td><td>{{ strtoupper($attempt->event_type) }}</td><td>{{ \Illuminate\Support\Carbon::parse($attempt->attempted_at)->format('d M, h:i A') }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">No failed sign-ins or lockouts recorded.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>
</div>
@endsection
