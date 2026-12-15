@php $tgUser = auth()->user(); @endphp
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