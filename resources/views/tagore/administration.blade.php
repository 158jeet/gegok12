<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tagore Administration</title>
    <style>
        body{font-family:system-ui,-apple-system,sans-serif;background:#f5f7f9;color:#17202a;margin:0}.wrap{max-width:1200px;margin:auto;padding:24px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px}.card{background:#fff;border:1px solid #e4e8ec;border-radius:14px;padding:20px;box-shadow:0 2px 8px #00000008}.wide{grid-column:1/-1}h1,h2{margin-top:0}label{display:block;font-size:13px;font-weight:600;margin:10px 0 5px}input,select,textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #ccd3da;border-radius:8px;font:inherit}button{margin-top:12px;padding:10px 15px;border:0;border-radius:8px;background:#17202a;color:white;font-weight:600;cursor:pointer}.msg{padding:12px;background:#eaf7ee;border-radius:8px;margin-bottom:16px}table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf0f2}.muted{color:#68737d;font-size:13px}@media(max-width:650px){.wrap{padding:14px}table{display:block;overflow:auto;white-space:nowrap}}
        .permission-role{border:1px solid #e4e8ec;border-radius:10px;padding:14px;margin:12px 0;background:#fbfcfd}.permission-role summary{font-weight:750;cursor:pointer}.permission-group{border:1px solid #e8edf1;border-radius:8px;padding:10px;margin:12px 0}.permission-group legend{font-weight:700;padding:0 6px}.permission-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:8px}.permission-grid label{display:flex;align-items:flex-start;gap:8px;padding:8px;border:1px solid #edf0f2;border-radius:7px;background:white;font-weight:500}.permission-grid input{width:auto;margin:2px 0 0}.permission-grid small{display:block;color:#68737d;font-size:11px;font-weight:400}.permission-role input[type=text]{max-width:100%}
    </style>
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}"><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<div class="wrap">
    <header class="tg-topbar">
      <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
        <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
        <div><strong>Tagore ERP</strong><span>Administration workspace</span></div>
      </a>
      <a class="tg-btn" href="{{ route('tagore.dashboard') }}">← Dashboard</a>
    </header>
    <h1>Tagore Administration</h1>
    <p class="muted">Group, institution, academic-year and role administration. Owner access only.</p>
    @if(session('success'))<div class="msg">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="msg">{{ $errors->first() }}</div>@endif

    @if(session('issued_credentials'))
      <section class="card wide" style="border:2px solid #19b77a"><h2>Generated credentials — copy now</h2><p>{{ session('issued_credentials.message') }}</p><p><b>{{ session('issued_credentials.name') }}</b> · {{ session('issued_credentials.email') }}</p><p style="font-size:20px;font-weight:800;word-break:break-all">{{ session('issued_credentials.password') }}</p><button type="button" onclick="navigator.clipboard.writeText(@js(session('issued_credentials.email').' / '.session('issued_credentials.password'))).then(()=>this.textContent='Copied')">Copy credentials</button></section>
    @endif
    <section class="card wide"><h2>Create user account</h2><p class="muted">Owner-only. Creates a login, assigns one role and institution, and generates a one-time password.</p>
      <form method="post" action="{{ route('tagore.admin.users.store') }}">@csrf
        <label>Full name</label><input name="name" required maxlength="150"><label>Email / login ID</label><input type="email" name="email" required><label>Mobile</label><input name="mobile_no">
        <label>Role</label><select name="role_id" required>@foreach($rolesList->where('code','!=','OWNER') as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
        <label>Institution</label><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select><button>Create account & generate password</button>
      </form>
    </section>
    <section class="card wide"><h2>Account access & password management</h2><div class="table-responsive"><table><thead><tr><th>User</th><th>ID</th><th>Role</th><th>Institution</th><th>Status</th><th>Actions</th></tr></thead><tbody>
      @forelse($assignments as $a)<tr><td>{{ $a->name }}<br><span class="muted">{{ $a->email }}</span></td><td>{{ $a->user_id }}</td><td>{{ $a->role_name }}</td><td>{{ $a->institution ?? 'Group-wide' }}</td><td>{{ $a->status === 'active' ? 'Active' : 'Disabled' }}</td><td>
      <form method="post" action="{{ route('tagore.admin.users.password',$a->user_id) }}">@csrf<button>Reset password</button></form><form method="post" action="{{ route('tagore.admin.users.status',$a->user_id) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $a->status === 'active' ? 'disabled' : 'active' }}"><button>{{ $a->status === 'active' ? 'Disable' : 'Enable' }}</button></form>
      </td></tr>@empty<tr><td colspan="6">No accounts with role assignments.</td></tr>@endforelse
    </tbody></table></div></section>
    <div class="grid">
        <section class="card">
            <h2>Tagore Group profile</h2>
            <p class="muted">Code: {{ $group?->code ?? '—' }} · Global Owner-managed identity and contact details.</p>
            <form method="post" action="{{ route('tagore.admin.group.update') }}">
                @csrf
                @method('PATCH')
                <label>Group name</label><input name="name" maxlength="150" required value="{{ old('name', $group?->name) }}">
                <label>Legal name</label><input name="legal_name" maxlength="190" value="{{ old('legal_name', $group?->legal_name) }}">
                <label>Group email</label><input type="email" name="email" maxlength="190" value="{{ old('email', $group?->email) }}">
                <label>Phone</label><input name="phone" maxlength="50" value="{{ old('phone', $group?->phone) }}">
                <label>Address</label><textarea name="address" rows="3" maxlength="2000">{{ old('address', $group?->address) }}</textarea>
                <button type="submit">Save group profile</button>
            </form>
        </section>

        <section class="card">
            <h2>Add Institution</h2>
            <form method="post" action="{{ url('/tagore/admin/institution') }}">
                @csrf
                <label>GegoK12 school</label>
                <select name="school_id" required>
                    @forelse($availableSchools as $school)
                        <option value="{{ $school->id }}">{{ $school->name }}</option>
                    @empty
                        <option value="" disabled>No unlinked GegoK12 schools available</option>
                    @endforelse
                </select>
                <label>Institution code</label><input name="code" placeholder="e.g. TPS" required>
                <label>Display name</label><input name="display_name" placeholder="e.g. Tagore Public School" required>
                <label>Type</label><input name="type" placeholder="e.g. school" value="">
                <button>Add institution</button>
            </form>
        </section>

        <section class="card wide">
            <h2>Institution portfolio & controls</h2>
            <p class="muted">Edit institute display details or suspend/reactivate access without deleting student, fee or academic records. At least one institution must remain active.</p>
            <div class="table-responsive"><table><thead><tr><th>Code</th><th>Institution details</th><th>GegoK12 school</th><th>Save</th></tr></thead><tbody>
            @forelse($institutionRegistry as $i)
                <tr>
                    <td>{{ $i->code }}</td>
                    <td>
                        <form id="institution-update-{{ $i->id }}" method="post" action="{{ route('tagore.admin.institutions.update', $i->id) }}">
                            @csrf
                            @method('PATCH')
                            <label>Display name</label><input name="display_name" maxlength="150" required value="{{ $i->display_name }}">
                            <label>Type</label><input name="type" maxlength="50" value="{{ $i->type }}">
                            <label>Status</label><select name="status"><option value="active" @selected($i->status === 'active')>Active</option><option value="inactive" @selected($i->status === 'inactive')>Suspended</option></select>
                        </form>
                    </td>
                    <td>{{ $i->school_name }}</td>
                    <td><button type="submit" form="institution-update-{{ $i->id }}">Save</button></td>
                </tr>
            @empty
                <tr><td colspan="4">No institutions configured.</td></tr>
            @endforelse
            </tbody></table></div>
        </section>

        <section class="card">
            <h2>Add Academic Year</h2>
            <form method="post" action="{{ url('/tagore/admin/academic-year') }}">
                @csrf
                <label>Institution</label><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}" data-school="{{ $i->school_id }}">{{ $i->display_name }}</option>@endforeach</select>
                <label>Name</label><input name="name" placeholder="e.g. 2026-27" required>
                <label>Start date</label><input type="date" name="start_date" required>
                <label>End date</label><input type="date" name="end_date" required>
                <label>Status</label><select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select>
                <button>Add academic year</button>
            </form>
        </section>

        <section class="card">
            <h2>Assign Role</h2>
            <form method="post" action="{{ url('/tagore/admin/role') }}">
                @csrf
                <label>User ID</label><input type="number" name="user_id" placeholder="GegoK12 user ID" required>
                <label>Role</label><select name="role_id" required>@foreach($rolesList->where('code','!=','OWNER') as $r)<option value="{{ $r->id }}">{{ $r->name }} ({{ $r->code }})</option>@endforeach</select>
                <label>Institution</label><select name="institution_id"><option value="">Group-wide / none</option>@foreach($institutions as $i)<option value="{{ $i->id }}" data-school="{{ $i->school_id }}">{{ $i->display_name }}</option>@endforeach</select>
                <button>Save role assignment</button>
            </form>
            <p class="muted">Institution assignment is mandatory in practice for non-owner operational roles.</p>
        </section>

        <section class="card wide">
            <h2>Roles & permissions</h2>
            <p class="muted">Create custom staff roles and tune module-level permissions. The global Owner role is locked and always retains full authority.</p>
            <details class="permission-role">
                <summary>Create a custom role</summary>
                <form method="post" action="{{ route('tagore.admin.roles.store') }}">
                    @csrf
                    <label>Role name</label><input type="text" name="name" maxlength="100" required placeholder="e.g. Hostel Superintendent">
                    <label>Role code</label><input type="text" name="code" maxlength="60" required pattern="[A-Za-z][A-Za-z0-9_]*" placeholder="e.g. HOSTEL_SUPERINTENDENT">
                    <label>Description</label><input type="text" name="description" maxlength="500" placeholder="Responsibilities and access boundary">
                    @foreach($permissionsByModule as $module => $modulePermissions)
                        <fieldset class="permission-group">
                            <legend>{{ ucfirst($module) }}</legend>
                            <div class="permission-grid">
                                @foreach($modulePermissions as $permission)
                                    @if(!in_array($permission->code, ['user.manage', 'scope.manage'], true))
                                        <label><input type="checkbox" name="permissions[]" value="{{ $permission->id }}"> <span>{{ $permission->action }}<small>{{ $permission->description ?: $permission->code }}</small></span></label>
                                    @endif
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                    <button type="submit">Create custom role</button>
                </form>
            </details>
            @foreach($rolesList->where('code', '!=', 'OWNER') as $role)
                <details class="permission-role">
                    <summary>{{ $role->name }} · {{ $role->code }}</summary>
                    <form method="post" action="{{ route('tagore.admin.roles.permissions', $role->id) }}">
                        @csrf
                        @method('PATCH')
                        @foreach($permissionsByModule as $module => $modulePermissions)
                            <fieldset class="permission-group">
                                <legend>{{ ucfirst($module) }}</legend>
                                <div class="permission-grid">
                                    @foreach($modulePermissions as $permission)
                                        @if(!in_array($permission->code, ['user.manage', 'scope.manage'], true))
                                            <label><input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $rolePermissionIds[$role->id] ?? [], true))> <span>{{ $permission->action }}<small>{{ $permission->description ?: $permission->code }}</small></span></label>
                                        @endif
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <button type="submit">Save {{ $role->name }} permissions</button>
                    </form>
                </details>
            @endforeach
        </section>

        <section class="card">
            <h2>Add Department</h2>
            <form method="post" action="{{ route('tagore.admin.department') }}">
                @csrf
                <label>Institution</label><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}" data-school="{{ $i->school_id }}">{{ $i->display_name }}</option>@endforeach</select>
                <label>Department name</label><input name="name" placeholder="e.g. Human Resources" required>
                <label>Department code</label><input name="code" placeholder="e.g. HR" required>
                <button>Add department</button>
            </form>
        </section>

        <section class="card">
            <h2>Assign Staff Department</h2>
            <form method="post" action="{{ route('tagore.admin.department.assign') }}">
                @csrf
                <label>Staff member</label><select name="user_id" required>@foreach($staff as $s)<option value="{{ $s->id }}" data-school="{{ $s->school_id }}">{{ $s->name }} — {{ $s->school_name }}</option>@endforeach</select>
                <label>Department</label><select name="department_id" required>@foreach($departments as $d)<option value="{{ $d->id }}" data-school="{{ $d->school_id }}">{{ $d->institution }} — {{ $d->name }}</option>@endforeach</select>
                <label>Designation</label><input name="designation" placeholder="e.g. Academic Coordinator">
                <label><input type="checkbox" name="is_primary" value="1" style="width:auto"> Primary department</label>
                <button>Save department assignment</button>
            </form>
        </section>

        <section class="card wide">
            <h2>Departments</h2>
            <div class="table-responsive"><table><thead><tr><th>Institution</th><th>Name</th><th>Code</th><th>Status</th></tr></thead><tbody>
            @forelse($departments as $d)<tr><td>{{ $d->institution }}</td><td>{{ $d->name }}</td><td>{{ $d->code }}</td><td>Active</td></tr>@empty<tr><td colspan="4">No departments configured.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="card wide">
            <h2>Academic Years</h2>
            <div class="table-responsive"><table><thead><tr><th>Name</th><th>Institution</th><th>Start</th><th>End</th><th>Status</th></tr></thead><tbody>
            @forelse($years as $y)<tr><td>{{ $y->name }}</td><td>{{ $y->institution ?? '—' }}</td><td>{{ $y->start_date }}</td><td>{{ $y->end_date }}</td><td>{{ $y->status }}</td></tr>@empty<tr><td colspan="5">No academic years configured.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="card wide">
            <h2>Active Role Assignments</h2>
            <div class="table-responsive"><table><thead><tr><th>User</th><th>User ID</th><th>Role</th><th>Institution</th></tr></thead><tbody>
            @forelse($assignments as $a)<tr><td>{{ $a->name }}</td><td>{{ $a->user_id }}</td><td>{{ $a->role_name }}</td><td>{{ $a->institution ?? 'Group-wide' }}</td></tr>@empty<tr><td colspan="4">No role assignments.</td></tr>@endforelse
            </tbody></table></div>
        </section>
    </div>
</div>
</body>
</html>
