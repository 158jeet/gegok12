<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Branch staff administration | Tagore ERP</title>
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}">
<style>
body{font-family:system-ui,sans-serif;background:#f5f7f9;color:#17202a;margin:0}.wrap{max-width:1180px;margin:auto;padding:24px}.card{background:#fff;border:1px solid #e4e8ec;border-radius:14px;padding:20px;margin:18px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}label{display:block;font-size:13px;font-weight:650;margin:10px 0 5px}select,button{font:inherit;padding:10px;border:1px solid #ccd3da;border-radius:8px}select{width:100%;background:white}button{background:#17202a;color:white;cursor:pointer;border:0}.danger{background:#8c2633}.muted{color:#68737d;font-size:13px}.msg{background:#eaf7ee;border-radius:8px;padding:12px;margin:12px 0}.table-responsive{overflow:auto}table{width:100%;border-collapse:collapse;min-width:650px}td,th{text-align:left;padding:11px;border-bottom:1px solid #edf0f2}form.inline{display:inline-block}@media(max-width:650px){.wrap{padding:12px}.card{padding:14px}}
</style>
</head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<main class="wrap">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Branch administration</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">← Dashboard</a></header>
<h1>Branch staff administration</h1>
<p class="muted">Manage staff role assignments only within your active institution memberships. Group settings, global accounts and privileged roles remain Owner-controlled.</p>
@if(session('success'))<div class="msg">{{ session('success') }}</div>@endif
@if($errors->any())<div class="msg">{{ $errors->first() }}</div>@endif
<section class="card"><h2>Your institution scope</h2><div class="grid">@foreach($institutions as $institution)<div><strong>{{ $institution->display_name }}</strong><div class="muted">School ID {{ $institution->school_id }}</div></div>@endforeach</div></section>
<section class="card"><h2>Assign a staff role</h2><form method="post" action="{{ route('tagore.branch-admin.staff.role') }}">@csrf
<label>Institution</label><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select>
<label>Staff member</label><select name="user_id" required><option value="">Choose staff member</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }} — {{ $person->email }} ({{ $person->school_name }})</option>@endforeach</select>
<label>Role</label><select name="role_id" required><option value="">Choose role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select>
<button type="submit">Assign role within institution</button></form><p class="muted">Student, parent, Owner, Principal and Branch Admin account types/roles cannot be assigned through this workspace.</p></section>
<section class="card"><h2>Active staff role assignments</h2><div class="table-responsive"><table><thead><tr><th>Staff member</th><th>Role</th><th>Institution</th><th>Action</th></tr></thead><tbody>
@forelse($assignments as $assignment)<tr><td>{{ $assignment->name }}<br><span class="muted">{{ $assignment->email }}</span></td><td>{{ $assignment->role_name }}</td><td>{{ $assignment->institution }}</td><td><form class="inline" method="post" action="{{ route('tagore.branch-admin.staff.role.revoke', $assignment->id) }}" onsubmit="return confirm('Revoke this role assignment for this institution?')">@csrf @method('DELETE')<button class="danger" type="submit">Revoke</button></form></td></tr>
@empty<tr><td colspan="4">No active staff role assignments in your institutions.</td></tr>@endforelse
</tbody></table></div></section>
</main>
</body></html>
