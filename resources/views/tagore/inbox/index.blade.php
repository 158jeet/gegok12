<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Inbox · Tagore ERP</title>
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<style>
.inbox-list{display:grid;gap:10px}.inbox-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:15px;border:1px solid var(--tg-line);border-radius:14px;background:var(--tg-card)}.inbox-item.unread{border-left:4px solid var(--tg-accent,#315efb)}.inbox-meta{font-size:12px;color:var(--tg-muted);margin-top:6px}.inbox-message{white-space:pre-wrap;overflow-wrap:anywhere;margin-top:7px}.inbox-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.inbox-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#315efb;margin-right:6px}
@media(max-width:600px){.inbox-item{grid-template-columns:1fr}.inbox-actions{justify-content:flex-start}}
</style>
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="tg-shell">
<header class="tg-topbar">
<a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Messages & notifications</span></div></a>
<div class="tg-top-actions"><a class="tg-btn" href="{{ route('tagore.dashboard') }}">Dashboard</a><a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a><form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button class="tg-btn" type="submit">Logout</button></form></div>
</header>
<main class="tg-main">
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
<section class="tg-hero"><h1>Inbox</h1><p>Your private school and ERP notifications. Only messages addressed to your signed-in account are shown.</p><div class="tg-hero-actions"><span class="tg-status">{{ $unreadCount }} unread</span>@if($unreadCount > 0)<form method="POST" action="{{ route('tagore.inbox.read-all') }}">@csrf<button class="tg-btn primary" type="submit">Mark all as read</button></form>@endif</div></section>
<section class="inbox-list" aria-label="Notifications">
@forelse($notifications as $notification)
<article class="inbox-item {{ $notification->read_at ? '' : 'unread' }}">
<div><div><strong>@if(!$notification->read_at)<span class="inbox-dot" aria-label="Unread"></span>@endif{{ $notification->display_title }}</strong></div><div class="inbox-meta">{{ \Illuminate\Support\Carbon::parse($notification->created_at)->format('d M Y, h:i A') }}</div><div class="inbox-message">{{ $notification->display_message }}</div></div>
<div class="inbox-actions">@if($notification->action_url)<a class="tg-btn" href="{{ $notification->action_url }}">Open</a>@endif @if(!$notification->read_at)<form method="POST" action="{{ route('tagore.inbox.read',$notification->id) }}">@csrf @method('PATCH')<button class="tg-btn" type="submit">Mark read</button></form>@else<span class="tg-status">Read</span>@endif</div>
</article>
@empty
<div class="tg-card tg-empty"><strong>You're all caught up</strong><span>New school updates and messages addressed to you will appear here.</span></div>
@endforelse
</section>
<div style="margin-top:16px">{{ $notifications->links() }}</div>
</main></div></body></html>
