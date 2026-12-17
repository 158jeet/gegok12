@php use Illuminate\Support\Str; @endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tasks | TagoreK12</title>
<style>
body{font-family:system-ui,-apple-system,sans-serif;margin:0;background:#f4f7fb;color:#172033}.shell{max-width:1200px;width:100%;box-sizing:border-box;margin:auto;padding:24px 16px 60px}.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px}.v{font-size:28px;font-weight:800}form{display:flex;gap:8px;flex-wrap:wrap}input,select,textarea,button{box-sizing:border-box;padding:9px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;font:inherit}textarea{min-height:80px;width:100%}.new{margin-top:16px}.new .row{display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:8px}.new .wide{grid-column:1/-1}table{width:100%;background:#fff;border-collapse:collapse;margin-top:16px;max-width:100%;display:block;overflow-x:auto}table tbody,table thead{white-space:nowrap}.new > table{display:block;overflow-x:auto;white-space:nowrap}th,td{padding:10px;border-bottom:1px solid #edf2f7;text-align:left;font-size:14px}a{text-decoration:none;color:#2563eb}.muted{color:#64748b}@media(max-width:800px){.cards{grid-template-columns:repeat(2,1fr)}.new .row{grid-template-columns:1fr 1fr}}@media(max-width:500px){.cards{grid-template-columns:1fr}.new .row{grid-template-columns:1fr}}
/* Task workspace redesign: compact, readable, responsive and action-oriented */
body.tg-app .shell{max-width:1500px!important;padding:26px clamp(14px,2.4vw,34px) 76px!important;overflow-x:clip}body.tg-app .task-queue{width:100%;max-width:100%;min-width:0}body.tg-app .tg-table-wrap.task-table-wrap{display:block;width:100%;max-width:100%;min-width:0;overflow-x:auto;overscroll-behavior-x:contain;box-sizing:border-box}body.tg-app .tg-table-wrap.task-table-wrap>.task-table{width:max-content;min-width:100%;max-width:none}
body.tg-app .shell>p:first-child{margin:0 0 12px;font-size:13px}
body.tg-app .shell>h1{margin:6px 0;font-size:clamp(26px,3vw,36px);letter-spacing:-1px}
body.tg-app .shell>h1+p{font-size:15px;max-width:760px;line-height:1.6}
body.tg-app .cards{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:12px!important;margin:18px 0}
body.tg-app .cards>.card{position:relative;overflow:hidden;min-width:0;padding:17px 19px!important;border-top:2px solid #19b77a!important}
body.tg-app .cards>.card small{font-size:13px;font-weight:750;letter-spacing:.02em}
body.tg-app .cards>.card .v{font-size:clamp(25px,2.4vw,34px);line-height:1.15;margin-top:9px}
body.tg-app .shell>.card{padding:21px!important;margin-top:14px!important}
body.tg-app .shell>.card h3{font-size:18px;margin-bottom:6px}
body.tg-app .shell>.card>p.muted{font-size:12px;line-height:1.55}
body.tg-app .shell form{gap:9px;align-items:center}
body.tg-app .shell input,body.tg-app .shell select,body.tg-app .shell textarea{font-size:14px;min-height:42px}
body.tg-app .shell textarea{min-height:76px}
body.tg-app .shell button{min-height:39px}
body.tg-app .shell form[method=get]{padding:12px;background:#171f29;border:1px solid #303d4d;border-radius:13px}
body.tg-app .shell table{display:table!important;width:100%;border-collapse:separate!important;border-spacing:0!important;border:1px solid #303d4d!important;border-radius:13px!important;margin:12px 0!important}
body.tg-app .shell table th{padding:13px 14px!important;font-size:12px;letter-spacing:.06em;white-space:nowrap}
body.tg-app .shell table td{padding:13px 14px!important;vertical-align:middle;font-size:14px}
body.tg-app .shell table td b{font-size:14px;line-height:1.45}
body.tg-app .shell table td .muted{font-size:12px;line-height:1.45;overflow-wrap:anywhere}
body.tg-app .shell table tbody tr:hover td{background:rgba(25,183,122,.045)!important}
body.tg-app .shell table td form{display:grid;grid-template-columns:minmax(110px,1fr) minmax(120px,1fr);gap:7px;min-width:235px}
body.tg-app .shell table td form button{grid-column:1/-1}
body.tg-app .shell table td form select,body.tg-app .shell table td form input{min-width:0;width:100%;font-size:11px;padding:8px!important}
body.tg-app .shell table td details>summary{cursor:pointer;display:inline-flex;padding:7px 10px;border:1px solid #3b4b5d;border-radius:8px;background:#263342;color:#edf2f7;font-size:11px;font-weight:800}
body.tg-app .shell table td details[open]{min-width:255px}
body.tg-app .shell table td details[open] form{margin-top:9px}
body.tg-app .shell>table{min-width:1000px}
body.tg-app .shell>table:last-of-type{min-width:1120px}
body.tg-app .shell>div:last-child nav{margin-top:14px}
body.tg-app .shell a{font-weight:650}
.task-alert{padding:12px 15px;border-radius:10px;margin:14px 0;font-size:13px;font-weight:650;border:1px solid transparent}
.task-alert-success{background:#123b2b;color:#bbf7d0;border-color:#176747}
.task-alert-error{background:#4a1d22;color:#fecaca;border-color:#7f1d1d}
@media(max-width:900px){body.tg-app .cards{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:600px){body.tg-app .shell{padding:18px 14px 64px!important;overflow-x:clip}body.tg-app .cards{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important}body.tg-app .cards>.card{padding:13px!important}body.tg-app .shell>.card{padding:15px!important;min-width:0;max-width:100%}body.tg-app .shell form[method=get]{display:grid;grid-template-columns:1fr}body.tg-app .shell table td form{min-width:240px}body.tg-app .shell .task-table-wrap,body.tg-app .shell div[style*="overflow:auto"]{width:100%;max-width:100%;min-width:0;overflow-x:auto;box-sizing:border-box}}
@media(max-width:760px){html,body.tg-app{width:100%;max-width:100%;overflow-x:hidden}body.tg-app .shell,body.tg-app .shell>* ,body.tg-app .task-queue,body.tg-app .task-section-heading,body.tg-app .shell>.card{box-sizing:border-box;min-width:0;max-width:100%}body.tg-app .task-hero>div,body.tg-app .task-hero-actions{min-width:0;max-width:100%}body.tg-app .task-hero-actions{width:100%}body.tg-app .task-table-wrap{display:block;width:100%;max-width:100%;min-width:0;overflow-x:auto!important}body.tg-app .task-table-wrap>table{width:max-content!important;min-width:100%!important;max-width:none!important}body.tg-app .task-section-heading{display:flex;flex-wrap:wrap;align-items:flex-start;gap:8px}body.tg-app .task-section-heading>*{min-width:0;max-width:100%}}
/* Keep wide task tables inside the mobile viewport; scroll within the table, not the page. */
@media(max-width:760px){
  html,body.tg-app{max-width:100%;overflow-x:hidden!important}
  body.tg-app .shell>table,
  body.tg-app .shell>table:last-of-type{
    display:block!important;
    width:100%!important;
    min-width:0!important;
    max-width:100%!important;
    overflow-x:auto!important;
    box-sizing:border-box!important;
  }
  body.tg-app .shell>table thead,
  body.tg-app .shell>table tbody{white-space:nowrap}
  body.tg-app .shell>table th,
  body.tg-app .shell>table td{max-width:70vw}
}
</style><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261204-ui-refresh1' }}"><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head><body class="tg-app tg-standalone-module">
@include('tagore.partials.workspace-navigation')
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="shell">
<header class="task-hero">
  <div>
    <a class="task-back" href="{{ route('tagore.dashboard') }}">Back to dashboard</a>
    <p class="task-eyebrow">PEOPLE OPERATIONS | WORK MANAGEMENT</p>
    <h1>Team tasks</h1>
    <p class="task-intro">A clear view of ownership, deadlines and delivery across your institutions.</p>
  </div>
  <div class="task-hero-actions">
    <a class="task-action task-action-secondary" href="#task-list">View work queue</a>
    <a class="task-action task-action-primary" href="#assign-work">+ Assign a task</a>
  </div>
</header>
@if(session('success'))<div class="task-alert task-alert-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="task-alert task-alert-error" role="alert"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="cards task-stats">@foreach([['Active work','open'],['Due today','due_today'],['Overdue','overdue'],['Completed','completed']] as [$l,$k])<div class="card"><small>{{ $l }}</small><div class="v">{{ $stats[$k] }}</div></div>@endforeach</div>
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
<div class="card" style="margin-top:16px"><h3 style="margin-top:0">Institution workload</h3><form method="get" style="margin-bottom:10px"><select name="institution_id" onchange="this.form.submit()"><option value="">All visible institutions</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected($selectedInstitutionId===$institution->id)>{{ $institution->display_name }}</option>@endforeach</select><input type="hidden" name="q" value="{{ request('q') }}"><input type="hidden" name="status" value="{{ request('status') }}"><input type="hidden" name="assigned_to" value="{{ request('assigned_to') }}"><input type="hidden" name="department_id" value="{{ request('department_id') }}"></form><div class="tg-table-wrap task-table-wrap" style="overflow-x:auto"><table class="task-table" style="margin-top:0"><tr><th>Employee</th><th>Active</th><th>Due today</th><th>Overdue</th><th>Completed</th><th>Total</th></tr>@forelse($workload as $person)<tr><td><a href="{{ route('tagore.tasks.employee', $person->id) }}"><b>{{ $person->name }}</b></a></td><td>{{ $person->active }}</td><td>{{ $person->due_today }}</td><td>{{ $person->overdue }}</td><td>{{ $person->completed }}</td><td>{{ $person->total }}</td></tr>@empty<tr><td colspan="6">No active employees found in this institution scope.</td></tr>@endforelse @if(($unassignedWorkload->total ?? 0) > 0)<tr><td><a href="{{ request()->fullUrlWithQuery(['assigned_to' => 'unassigned']) }}"><b>Unassigned</b></a></td><td>{{ $unassignedWorkload->active }}</td><td>—</td><td>{{ $unassignedWorkload->overdue }}</td><td>{{ $unassignedWorkload->completed }}</td><td>{{ $unassignedWorkload->total }}</td></tr>@endif</table></div></div>
<div class="card" style="margin-top:16px"><h3 style="margin-top:0">Department workload</h3><div class="tg-table-wrap task-table-wrap" style="overflow-x:auto"><table class="task-table" style="margin-top:0"><tr><th>Department</th><th>Active</th><th>Overdue</th><th>Blocked</th><th>Completed</th><th>Total</th></tr>@forelse($departmentWorkload as $dept)<tr><td><a href="{{ request()->fullUrlWithQuery(['department_id' => $dept->id]) }}"><b>{{ $dept->name }}</b></a></td><td>{{ $dept->active }}</td><td>{{ $dept->overdue }}</td><td>{{ $dept->blocked }}</td><td>{{ $dept->completed }}</td><td>{{ $dept->total }}</td></tr>@empty<tr><td colspan="6">No departments configured.</td></tr>@endforelse</table></div></div>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
<div class="card new"><h3>Recurring task templates</h3><p class="muted">Automatically create routine work on a daily, weekly or monthly schedule.</p>
<form method="post" action="{{ route('tagore.task-templates.store') }}">@csrf<div class="row">
<select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select>
<select name="assigned_to"><option value="">Unassigned</option>@foreach($assignees as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select>
<select name="department_id"><option value="">Department from assignee</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select>
<select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select>
<input name="title" placeholder="Recurring task title" required>
<select name="frequency"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select>
<select name="day_of_week"><option value="">Weekly day</option><option value="1">Monday</option><option value="2">Tuesday</option><option value="3">Wednesday</option><option value="4">Thursday</option><option value="5">Friday</option><option value="6">Saturday</option><option value="0">Sunday</option></select>
<input type="number" name="day_of_month" min="1" max="28" placeholder="Monthly day (1-28)">
<input type="time" name="run_at" value="09:00" required>
<input type="number" name="due_after_minutes" min="1" max="10080" placeholder="Due after minutes">
<textarea class="wide" name="description" placeholder="Instructions for each generated task"></textarea>
</div><button type="submit">Create recurring template</button></form>
@if($templates->isNotEmpty())<div class="tg-table-wrap task-table-wrap" style="overflow-x:auto"><table><tr><th>Template</th><th>Schedule</th><th>Assignee</th><th>Next run</th><th>Status</th><th>Action</th></tr>@foreach($templates as $template)<tr>
<td><b>{{ $template->title }}</b><br><span class="muted">{{ $template->department_name ?: 'No department' }}</span></td>
<td>{{ ucfirst($template->frequency) }} at {{ substr($template->run_at,0,5) }}</td><td>{{ $template->assignee_name ?: 'Unassigned' }}</td>
<td>{{ $template->next_run_at ? date('d M Y H:i',strtotime($template->next_run_at)) : '—' }}</td><td>{{ $template->active ? 'Active' : 'Paused' }}</td>
<td><form method="post" action="{{ route('tagore.task-templates.toggle',$template->id) }}">@csrf @method('PATCH')<button>{{ $template->active ? 'Pause' : 'Activate' }}</button></form></td>
</tr>@endforeach</table></div>@endif</div>
@endif
<div class="card new" id="assign-work"><div class="task-section-heading"><div><p class="task-eyebrow">GET WORK MOVING</p><h3>Assign a task</h3><p class="muted">Set one owner, a clear outcome and a realistic deadline.</p></div><span class="task-step">CREATE TASK</span></div><form method="post" action="{{ route('tagore.tasks.store') }}">@csrf<div class="row"><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select><select name="assigned_to"><option value="">Unassigned</option>@foreach($assignees as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select><select name="department_id"><option value="">Department from assignee</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected(request('department_id') == $department->id)>{{ $department->name }}</option>@endforeach</select><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select><input type="datetime-local" name="due_at"></div><div class="row" style="margin-top:8px"><input class="wide" name="title" placeholder="Task title" required></div><div class="row" style="margin-top:8px"><textarea class="wide" name="description" placeholder="Expected output / instructions"></textarea></div><button style="margin-top:8px">Create task</button></form></div>
<section class="task-queue" id="task-list"><div class="task-section-heading"><div><p class="task-eyebrow">EXECUTION</p><h3>Work queue</h3><p class="muted">Search, filter and update progress without leaving this page.</p></div><span class="task-step">{{ $tasks->total() }} tasks</span></div><form class="task-filters" method="get" style="margin-top:16px"><input type="hidden" name="institution_id" value="{{ $selectedInstitutionId }}"><input type="hidden" name="department_id" value="{{ request('department_id') }}"><input type="hidden" name="assigned_to" value="{{ request('assigned_to') }}"><input name="q" value="{{ request('q') }}" placeholder="Search tasks"><select name="status"><option value="">All status</option>@foreach(['open','in_progress','blocked','completed','cancelled'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select><button>Apply filters</button></form>
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<div class="card" style="margin-top:16px"><h3 style="margin-top:0">Manager reviews</h3>@if($managerReviews->isEmpty())<div class="muted">No manager reviews recorded yet.</div>@else<div class="tg-table-wrap task-table-wrap" style="overflow-x:auto"><table class="task-table" style="margin-top:0"><tr><th>Date</th><th>Employee</th><th>Task</th><th>Outcome</th><th>Manager</th><th>Notes</th><th>Follow-up</th></tr>@foreach($managerReviews as $review)<tr><td>{{ date('d M Y H:i', strtotime($review->created_at)) }}</td><td>{{ $review->employee_name }}</td><td>{{ $review->task_title ?: '—' }}</td><td>{{ ucfirst(str_replace('_',' ',$review->outcome)) }}</td><td>{{ $review->manager_name }}</td><td>{{ Str::limit($review->notes,120) }}</td><td>{{ $review->follow_up_at ? date('d M Y H:i', strtotime($review->follow_up_at)) : '—' }}</td></tr>@endforeach</table></div>@endif</div>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
<div class="card" style="margin-top:16px"><h3 style="margin-top:0">Automation health</h3>
<div class="cards" style="grid-template-columns:repeat(3,1fr)">
<div><div class="muted">Active templates</div><div class="v">{{ $templateHealth['active'] }}</div></div>
<div><div class="muted">Failed runs · 7 days</div><div class="v">{{ $templateHealth['failed'] }}</div></div>
<div><div class="muted">Last successful run</div><div style="font-weight:700">{{ $templateHealth['last_success'] ? date('d M Y H:i', strtotime($templateHealth['last_success'])) : 'Never' }}</div></div>
</div>
@if($templateRuns->isNotEmpty())<div style="overflow:auto"><table><tr><th>Template</th><th>Scheduled</th><th>Status</th><th>Generated task</th><th>Completed</th><th>Error</th></tr>
@foreach($templateRuns as $run)<tr><td>{{ $run->template_title }}</td><td>{{ date('d M Y H:i', strtotime($run->scheduled_for)) }}</td><td>{{ ucfirst($run->status) }}</td><td>{{ $run->task_title ?: '—' }}</td><td>{{ $run->completed_at ? date('d M Y H:i', strtotime($run->completed_at)) : '—' }}</td><td>{{ $run->error_message ? Str::limit($run->error_message,120) : '—' }}</td></tr>@endforeach</table></div>@else<div class="muted">No recurring executions recorded yet.</div>@endif
</div>
@endif
<div class="card" style="margin-top:16px"><h3 style="margin-top:0">Recent activity</h3>@if($recentActivity->isEmpty())<div class="muted">No task activity recorded yet.</div>@else<div class="tg-table-wrap task-table-wrap" style="overflow-x:auto"><table class="task-table" style="margin-top:0"><tr><th>Time</th><th>Task</th><th>Event</th><th>Actor</th></tr>@foreach($recentActivity as $event)<tr><td>{{ date('d M Y H:i', strtotime($event->created_at)) }}</td><td>{{ $event->task_title }}</td><td>{{ ucfirst(str_replace('_',' ',$event->event_type)) }}</td><td>{{ $event->actor_name ?: 'System' }}</td></tr>@endforeach</table></div>@endif</div>
<div class="tg-table-wrap task-table-wrap"><table class="task-table"><tr><th>Task</th><th>Department</th><th>Assignee</th><th>Priority</th><th>Status</th><th>Progress</th><th>Due</th>@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<th>Review</th>@endif<th>Update</th></tr>@forelse($tasks as $task)<tr><td class="task-title-cell"><b>{{ $task->title }}</b><br><span class="muted">{{ Str::limit($task->description,100) }}</span></td><td>{{ optional($departments->firstWhere('id', $task->department_id))->name ?: '—' }}</td><td>{{ $task->assigned_to ? optional($assignees->firstWhere('id', $task->assigned_to))->name : 'Unassigned' }}</td><td><span class="task-priority priority-{{ strtolower($task->priority) }}">{{ ucfirst($task->priority) }}</span></td><td><span class="task-status status-{{ $task->status }}">{{ ucfirst(str_replace('_',' ',$task->status)) }}</span></td><td><div class="task-progress"><span><i style="width:{{ (int) $task->progress }}%"></i></span><b>{{ (int) $task->progress }}%</b></div></td><td>{{ optional($task->due_at)->format('d M Y H:i') ?: '—' }}</td>@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())<td><form method="post" action="{{ route('tagore.tasks.review',$task->id) }}"><details><summary>Review</summary>@csrf<select name="review_type"><option value="follow_up">Follow-up</option><option value="performance">Performance</option><option value="recognition">Recognition</option><option value="corrective">Corrective</option></select><select name="outcome"><option value="note">Note</option><option value="positive">Positive</option><option value="needs_attention">Needs attention</option><option value="action_required">Action required</option></select><textarea name="notes" placeholder="Manager review note" required></textarea><label><input type="checkbox" name="action_required" value="1"> Action required</label><input type="datetime-local" name="follow_up_at"><button>Record review</button></details></form></td>@endif<td><form method="post" action="{{ route('tagore.tasks.update',$task->id) }}">@csrf @method('PATCH')<select name="status">@foreach(['open','in_progress','blocked','completed','cancelled'] as $s)<option value="{{ $s }}" @selected($task->status===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select><select name="assigned_to"><option value="">Unassigned</option>@foreach($assignees as $user)<option value="{{ $user->id }}" @selected((int)$task->assigned_to === (int)$user->id)>{{ $user->name }}</option>@endforeach</select><select name="department_id"><option value="">No department</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((int)$task->department_id === (int)$department->id)>{{ $department->name }}</option>@endforeach</select><input name="progress" type="number" min="0" max="100" value="{{ $task->progress }}" style="width:65px"><button>Save</button></form></td></tr>@empty<tr><td colspan="9">No tasks found.</td></tr>@endforelse</table></div><div class="task-pagination">{{ $tasks->links() }}</div>
</section></div></body></html>
