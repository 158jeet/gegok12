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
@endphp
<header class="tg-topbar tg-shell-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
        <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
        <div><strong>Tagore ERP</strong><span>Tagore Group of Institutions</span></div>
    </a>
    <div class="tg-top-actions">
        <div class="tg-user"><div class="tg-avatar">{{ strtoupper(substr($tgUser->name ?? 'T', 0, 1)) }}</div><span>{{ $tgUser->name ?? 'User' }}</span></div>
        <a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a>
        <form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button type="submit" class="tg-btn" aria-label="Log out of Tagore ERP">Logout</button></form>
    </div>
</header>