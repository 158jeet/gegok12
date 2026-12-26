<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class OperationsController extends Controller
{
    private const MODULES = [
        'payroll'=>'Payroll & HR','inventory'=>'Inventory & Assets','expense'=>'Expenses & Purchases',
        'transport'=>'Transport & GPS','hostel'=>'Hostel / Boarding','alumni'=>'Alumni',
        'visitor'=>'Visitors','gatepass'=>'Gate Pass','survey'=>'Feedback & Surveys',
        'notification'=>'Communication','course'=>'Academic & Skill Courses',
        'content'=>'Learning Content','report'=>'Custom Reports','social'=>'Internal Social',
        'website'=>'Website CMS','store'=>'Student Store','fee-plan'=>'Fee Financing',
        'integration'=>'Integrations','automation'=>'Automation','creative'=>'Branded Creatives',
    ];

    private const ACCESS = [
        'payroll'=>['OWNER','PRINCIPAL','ACCOUNTS','HR'],'inventory'=>['OWNER','PRINCIPAL','ACCOUNTS','MESS_INCHARGE','HOSTEL_SUPERINTENDENT'],'expense'=>['OWNER','PRINCIPAL','ACCOUNTS'],
        'transport'=>['OWNER','PRINCIPAL','TRANSPORT','TRANSPORT_INCHARGE'],'hostel'=>['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'],'alumni'=>['OWNER','PRINCIPAL','COORDINATOR'],
        'visitor'=>['OWNER','PRINCIPAL','COORDINATOR'],'gatepass'=>['OWNER','PRINCIPAL','COORDINATOR','HOSTEL_SUPERINTENDENT','WARDEN'],'survey'=>['OWNER','PRINCIPAL','COORDINATOR','TEACHER'],
        'notification'=>['OWNER','PRINCIPAL','COORDINATOR'],
        'course'=>['OWNER','PRINCIPAL','COORDINATOR','TEACHER'],'content'=>['OWNER','PRINCIPAL','COORDINATOR','TEACHER'],
        'report'=>['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS'],'social'=>['OWNER','PRINCIPAL','COORDINATOR','TEACHER'],
        'website'=>['OWNER','PRINCIPAL','COORDINATOR'],'store'=>['OWNER','PRINCIPAL','ACCOUNTS'],'fee-plan'=>['OWNER','PRINCIPAL','ACCOUNTS'],
        'integration'=>['OWNER'],'automation'=>['OWNER','PRINCIPAL','COORDINATOR'],'creative'=>['OWNER','PRINCIPAL','COORDINATOR'],
    ];

    private const COLUMNS = [
        'payroll'=>['employee_id','month','gross_amount','deductions','net_amount','status'],
        'inventory'=>['item_name','category','sku','quantity','unit','reorder_level','unit_cost','vendor','status'],
        'expense'=>['expense_date','category','description','amount','vendor','status','approved_by'],
        'transport'=>['vehicle_no','route_name','driver_name','capacity','gps_device_id','status'],
        'hostel'=>['hostel_name','room_no','bed_no','student_id','check_in','check_out','status'],
        'alumni'=>['student_id','passout_year','course','phone','email','current_org','notes'],
        'visitor'=>['visitor_name','phone','purpose','host_name','check_in','check_out','otp','status'],
        'gatepass'=>['student_id','pass_type','reason','valid_from','valid_until','approved_by','status'],
        'survey'=>['title','audience','is_anonymous','questions_json','status','published_at'],
        'notification'=>['channel','audience','title','message','scheduled_at','status','sent_count','failed_count'],
        'course'=>['title','code','description','grade_range','capacity','fee','status'],
        'content'=>['title','content_type','path','grade_range','subject','access_json','status'],
        'report'=>['name','module','definition_json','schedule','format','recipients_json','status'],
        'social'=>['author_id','post_type','title','body','group_name','attachment_path','status'],
        'website'=>['slug','title','body','meta_title','meta_description','published_at','status'],
        'store'=>['product_name','sku','category','price','stock','reorder_level','status'],
        'fee-plan'=>['name','description','amount','tenure','emi_amount','provider','status'],
        'integration'=>['name','provider','type','config_json','last_sync_at','status'],
        'automation'=>['name','module','trigger','action','schedule','last_run_at','next_run_at','status'],
        'creative'=>['name','template_type','template_json','brand_json','status'],
    ];

    private const REQUIRED_FIELDS = [
        'payroll'=>['employee_id','month'],
        'inventory'=>['item_name'],
        'expense'=>['expense_date','category','description','amount'],
        'transport'=>['vehicle_no','route_name'],
        'hostel'=>['hostel_name','room_no'],
        'alumni'=>['student_id'],
        'visitor'=>['visitor_name','purpose'],
        'gatepass'=>['student_id','pass_type','reason'],
        'survey'=>['title'],
        'notification'=>['channel','title','message'],
        'course'=>['title','code'],
        'content'=>['title','content_type'],
        'report'=>['name','module'],
        'social'=>['title','body'],
        'website'=>['slug','title'],
        'store'=>['product_name'],
        'fee-plan'=>['name','amount'],
        'integration'=>['name','provider','type'],
        'automation'=>['name','module','trigger','action'],
        'creative'=>['name','template_type'],
    ];

    private const STATUS_OPTIONS = [
        'payroll'=>['draft','pending','processed','approved','paid','failed','cancelled'],
        'inventory'=>['active','inactive','discontinued','out_of_stock'],
        'expense'=>['draft','pending','submitted','approved','rejected','paid','cancelled'],
        'transport'=>['active','inactive','maintenance','retired'],
        'hostel'=>['active','occupied','vacant','checked_in','checked_out'],
        'alumni'=>['active','inactive'],
        'visitor'=>['pending','checked_in','checked_out','denied','cancelled'],
        'gatepass'=>['pending','approved','rejected','used','expired','cancelled'],
        'survey'=>['draft','active','published','closed','archived'],
        'notification'=>['draft','scheduled','queued','sent','failed','cancelled'],
        'course'=>['draft','active','published','archived'],
        'content'=>['draft','active','published','archived'],
        'report'=>['draft','active','scheduled','failed','archived'],
        'social'=>['draft','pending','approved','published','rejected','archived'],
        'website'=>['draft','published','archived'],
        'store'=>['active','inactive','out_of_stock'],
        'fee-plan'=>['draft','active','paused','completed','defaulted','cancelled'],
        'integration'=>['active','inactive','connected','disconnected','error'],
        'automation'=>['draft','active','paused','failed'],
        'creative'=>['draft','active','archived'],
    ];

    private const TABLES = [
        'payroll'=>'payroll','inventory'=>'inventory','expense'=>'expense','transport'=>'transport','hostel'=>'hostel',
        'alumni'=>'alumni','visitor'=>'visitor','gatepass'=>'gatepass','survey'=>'survey','notification'=>'notification',
        'course'=>'course','content'=>'content','report'=>'report','social'=>'social',
        'website'=>'website','store'=>'store','fee-plan'=>'fee_plan','integration'=>'integration',
        'automation'=>'automation','creative'=>'creative',
    ];

    public function undoIndex(Request $request): View
    {
        $roles = $this->roles((int) $request->user()->id);
        abort_unless($roles->contains('OWNER'), 403);

        $events = DB::table('tagore_audit_events as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.action', 'like', 'OPERATIONS_%')
            ->where('a.entity_type', 'like', 'tagore_%_records')
            ->orderByDesc('a.id')
            ->limit(100)
            ->get(['a.id', 'a.institution_id', 'a.action', 'a.entity_type', 'a.entity_id', 'a.created_at', 'u.name as actor_name']);

        $undoneIds = DB::table('tagore_audit_events')
            ->where('entity_type', 'tagore_operations_undo')
            ->whereIn('entity_id', $events->pluck('id')->all())
            ->pluck('entity_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $events->each(function ($event) use ($undoneIds) {
            $event->undone = in_array((int) $event->id, $undoneIds, true);
            $event->module = str_replace(['tagore_', '_records'], '', (string) $event->entity_type);
        });

        return view('tagore.operations.undo', compact('events'));
    }

    public function undo(Request $request, int $eventId)
    {
        $roles = $this->roles((int) $request->user()->id);
        abort_unless($roles->contains('OWNER'), 403);

        DB::transaction(function () use ($request, $eventId) {
            $event = DB::table('tagore_audit_events')
                ->where('id', $eventId)
                ->where('action', 'like', 'OPERATIONS_%')
                ->where('entity_type', 'like', 'tagore_%_records')
                ->lockForUpdate()
                ->first();
            abort_unless($event, 404);

            $alreadyUndone = DB::table('tagore_audit_events')
                ->where('entity_type', 'tagore_operations_undo')
                ->where('entity_id', $eventId)
                ->exists();
            abort_if($alreadyUndone, 422, 'This change has already been undone.');

            $laterChange = DB::table('tagore_audit_events as later')
                ->where('later.entity_type', $event->entity_type)
                ->where('later.entity_id', $event->entity_id)
                ->where('later.id', '>', $event->id)
                ->where('later.action', 'like', 'OPERATIONS_%')
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('tagore_audit_events as reversal')
                        ->where('reversal.entity_type', 'tagore_operations_undo')
                        ->whereColumn('reversal.entity_id', 'later.id');
                })
                ->exists();
            abort_if($laterChange, 422, 'A newer change exists for this record. Undo the latest change first.');

            $module = str_replace(['tagore_', '_records'], '', (string) $event->entity_type);
            abort_unless(isset(self::TABLES[$module]), 422, 'This record type cannot be restored by the Operations Undo Center.');
            $table = $this->table($module);
            $old = null;
            $new = null;
            if ($event->old_values_json) {
                $old = json_decode($event->old_values_json, true);
                abort_if(json_last_error() !== JSON_ERROR_NONE || !is_array($old), 422, 'The previous audit snapshot is invalid.');
            }
            if ($event->new_values_json) {
                $new = json_decode($event->new_values_json, true);
                abort_if(json_last_error() !== JSON_ERROR_NONE || !is_array($new), 422, 'The current audit snapshot is invalid.');
            }

            if ($event->action === 'OPERATIONS_CREATED') {
                $row = DB::table($table)->where('id', $event->entity_id)->lockForUpdate()->first();
                abort_unless($row, 404, 'The created record no longer exists.');
                foreach (($new ?? []) as $column => $value) {
                    abort_unless(property_exists($row, $column) && $row->{$column} == $value, 422, 'The record changed outside its audit history; it was not deleted.');
                }
                DB::table($table)->where('id', $event->entity_id)->delete();
                $operation = 'deleted_created_record';
            } elseif ($event->action === 'OPERATIONS_UPDATED') {
                abort_unless(is_array($old) && isset($old['id']), 422, 'The previous record snapshot is unavailable.');
                $row = DB::table($table)->where('id', $event->entity_id)->lockForUpdate()->first();
                abort_unless($row, 404, 'The updated record no longer exists.');
                foreach (($new ?? []) as $column => $value) {
                    abort_unless(property_exists($row, $column) && $row->{$column} == $value, 422, 'The record changed outside its audit history; it was not overwritten.');
                }
                unset($old['id'], $old['created_at']);
                $old['updated_at'] = now();
                DB::table($table)->where('id', $event->entity_id)->update($old);
                $operation = 'restored_previous_values';
            } elseif ($event->action === 'OPERATIONS_DELETED') {
                abort_unless(is_array($old) && isset($old['id']), 422, 'The deleted record snapshot is unavailable.');
                $exists = DB::table($table)->where('id', $event->entity_id)->exists();
                abort_if($exists, 422, 'A record with this ID already exists; it was not overwritten.');
                $old['updated_at'] = now();
                DB::table($table)->insert($old);
                $operation = 'restored_deleted_record';
            } else {
                abort(422, 'This operation type cannot be undone.');
            }

            DB::table('tagore_audit_events')->insert([
                'user_id' => (int) $request->user()->id,
                'institution_id' => (int) ($event->institution_id ?? 0),
                'action' => 'OPERATIONS_UNDONE',
                'entity_type' => 'tagore_operations_undo',
                'entity_id' => $eventId,
                'old_values_json' => null,
                'new_values_json' => json_encode(['operation' => $operation, 'module' => $module, 'record_id' => (int) $event->entity_id]),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('tagore.operations.undo.index')->with('success', 'The selected change was safely reversed.');
    }

    public function index(Request $request): View
    {
        $roles = $this->roles((int) $request->user()->id);
        $allowed = array_filter(
            self::MODULES,
            fn ($label, $key) => $roles->contains('OWNER') || $roles->intersect(self::ACCESS[$key] ?? [])->isNotEmpty(),
            ARRAY_FILTER_USE_BOTH
        );

        $module = (string) $request->query('module', array_key_first($allowed));
        abort_unless(isset($allowed[$module]), 403);

        $institutionIds = $this->institutionIds($request, $roles);
        $institutionId = $this->selectedInstitutionId($request, $roles, $institutionIds);
        $table = $this->table($module);

        $rows = DB::table($table)
            ->whereIn('institution_id', $institutionIds ?: [-1])
            ->orderByDesc('id')
            ->simplePaginate(20)
            ->withQueryString();

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $institutionIds ?: [-1])
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id','display_name']);

        return view('tagore.operations.index', [
            'modules'=>$allowed,
            'columns'=>self::COLUMNS[$module],
            'module'=>$module,
            'moduleTitle'=>self::MODULES[$module],
            'rows'=>$rows,
            'roles'=>$roles,
            'institutions'=>$institutions,
            'institutionId'=>$institutionId,
            'statusOptions'=>self::STATUS_OPTIONS[$module] ?? ['active','inactive'],
            'requiredFields'=>self::REQUIRED_FIELDS[$module] ?? [],
        ]);
    }

    public function store(Request $request, string $module)
    {
        $this->authorizeModule($request, $module);
        $roles = $this->roles((int) $request->user()->id);
        $institutionIds = $this->institutionIds($request, $roles);
        $institutionId = $this->selectedInstitutionId($request, $roles, $institutionIds);
        $data = $this->validated($request, $module);
        $data['institution_id'] = $institutionId;

        $id = DB::table($this->table($module))->insertGetId($data + ['created_at'=>now(),'updated_at'=>now()]);
        $this->audit($request, $module, $id, 'created', null, $data);

        return back()->with('success', self::MODULES[$module].' record created (#'.$id.').');
    }

    public function update(Request $request, string $module, int $id)
    {
        $this->authorizeModule($request, $module);
        $roles = $this->roles((int) $request->user()->id);
        $institutionIds = $this->institutionIds($request, $roles);
        $row = DB::table($this->table($module))->where('id',$id)->first();
        abort_unless($row,404);
        abort_unless(in_array((int) $row->institution_id, $institutionIds, true),403);

        $data = $this->validated($request, $module);
        DB::table($this->table($module))->where('id',$id)->update($data+['updated_at'=>now()]);
        $this->audit($request, $module, $id, 'updated', $row, $data);

        return back()->with('success','Record updated.');
    }

    public function destroy(Request $request, string $module, int $id)
    {
        $this->authorizeModule($request, $module);
        $roles = $this->roles((int) $request->user()->id);
        $institutionIds = $this->institutionIds($request, $roles);
        $row = DB::table($this->table($module))->where('id',$id)->first();
        abort_unless($row,404);
        abort_unless(in_array((int) $row->institution_id, $institutionIds, true),403);

        DB::table($this->table($module))->where('id',$id)->delete();
        $this->audit($request, $module, $id, 'deleted', $row, null);

        return back()->with('success','Record deleted.');
    }

    private function validated(Request $request, string $module): array
    {
        abort_unless(isset(self::COLUMNS[$module]),404);

        $input = $request->only(self::COLUMNS[$module]);
        $rules = [];
        $numeric = [
            'employee_id','gross_amount','deductions','net_amount','quantity','reorder_level','unit_cost',
            'amount','approved_by','capacity','student_id','passout_year','owner_id','version','sent_count',
            'failed_count','fee','author_id','price','stock','tenure','emi_amount',
        ];
        $integers = ['employee_id','approved_by','capacity','student_id','passout_year','owner_id','version','sent_count','failed_count','stock','tenure'];
        $dates = ['expense_date','check_in','check_out','valid_from','valid_until','published_at','scheduled_at','last_sync_at','last_run_at','next_run_at'];

        foreach (self::COLUMNS[$module] as $column) {
            $required = in_array($column, self::REQUIRED_FIELDS[$module] ?? [], true);
            if (str_ends_with($column, '_json')) {
                $value = $input[$column] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    $decoded = json_decode($value, true);
                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                        abort(422, 'Invalid JSON field: '.$column);
                    }
                    $input[$column] = $decoded;
                } elseif (is_string($value) && trim($value) === '') {
                    $input[$column] = null;
                } elseif ($value !== null && !is_array($value)) {
                    abort(422, 'Invalid JSON field: '.$column);
                }
                $rules[$column] = ($required ? 'required' : 'nullable').'|array';
            } elseif ($column === 'status') {
                $allowed = self::STATUS_OPTIONS[$module] ?? ['active','inactive'];
                $rules[$column] = ($required ? 'required' : 'nullable').'|string|in:'.implode(',', $allowed);
            } elseif (in_array($column, $numeric, true)) {
                $rules[$column] = ($required ? 'required' : 'nullable').'|numeric|min:0';
                if (in_array($column, $integers, true)) {
                    $rules[$column] .= '|integer';
                }
            } elseif ($column === 'is_anonymous') {
                $rules[$column] = ($required ? 'required' : 'nullable').'|boolean';
            } elseif ($column === 'email') {
                $rules[$column] = ($required ? 'required' : 'nullable').'|email|max:190';
            } elseif (in_array($column, $dates, true) || str_ends_with($column, '_at')) {
                $rules[$column] = ($required ? 'required' : 'nullable').'|date';
            } else {
                $rules[$column] = ($required ? 'required' : 'nullable').'|string|max:5000';
            }
        }

        $validated = Validator::make($input, $rules)->validate();

        // HTML number inputs submit an empty value as null. The operations tables
        // define zero defaults for these counters, but an explicit NULL bypasses
        // the database default and causes inserts to fail on NOT NULL columns.
        $numericDefaults = [
            'quantity' => 0,
            'reorder_level' => 0,
            'capacity' => 0,
            'stock' => 0,
            'version' => 0,
            'sent_count' => 0,
            'failed_count' => 0,
        ];
        foreach ($numericDefaults as $column => $default) {
            if (in_array($column, self::COLUMNS[$module], true)
                && array_key_exists($column, $validated)
                && $validated[$column] === null) {
                $validated[$column] = $default;
            }
        }

        foreach (self::COLUMNS[$module] as $column) {
            if (str_ends_with($column, '_json') && isset($validated[$column]) && is_array($validated[$column])) {
                $validated[$column] = json_encode($validated[$column], JSON_THROW_ON_ERROR);
            }
        }

        return $validated;
    }

    private function authorizeModule(Request $request, string $module): void
    {
        abort_unless(isset(self::MODULES[$module]),404);
        $roles = $this->roles((int) $request->user()->id);
        abort_unless($roles->contains('OWNER') || $roles->intersect(self::ACCESS[$module] ?? [])->isNotEmpty(),403);
    }

    private function institutionIds(Request $request, $roles): array
    {
        if ($roles->contains('OWNER')) {
            return DB::table('tagore_institutions')->where('status','active')->pluck('id')->map(fn($id)=>(int)$id)->all();
        }

        return DB::table('tagore_user_roles')
            ->where('user_id',$request->user()->id)
            ->where('status','active')
            ->whereNotNull('institution_id')
            ->pluck('institution_id')
            ->map(fn($id)=>(int)$id)
            ->unique()
            ->values()
            ->all();
    }

    private function selectedInstitutionId(Request $request, $roles, array $institutionIds): int
    {
        $requested = (int) $request->input('institution_id');
        if ($roles->contains('OWNER')) {
            if ($requested <= 0) {
                abort_unless(count($institutionIds) > 0, 403);
                return (int) $institutionIds[0];
            }

            abort_unless(in_array($requested, $institutionIds, true), 403);
            return $requested;
        }

        abort_unless(count($institutionIds) > 0, 403);
        if ($requested > 0) {
            abort_unless(in_array($requested, $institutionIds, true), 403);
            return $requested;
        }

        return (int) $institutionIds[0];
    }

    private function table(string $module): string
    {
        return 'tagore_'.self::TABLES[$module].'_records';
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$userId)
            ->where('ur.status','active')
            ->pluck('r.code')
            ->unique()
            ->values();
    }

    private function audit(Request $request, string $module, int $id, string $action, $old, $new): void
    {
        if (!DB::getSchemaBuilder()->hasTable('tagore_audit_events')) {
            return;
        }

        DB::table('tagore_audit_events')->insert([
            'user_id'=>(int)$request->user()->id,
            'institution_id'=>(int)($request->input('institution_id') ?: ($old->institution_id ?? 0)),
            'action'=>'OPERATIONS_'.strtoupper($action),
            'entity_type'=>'tagore_'.$module.'_records',
            'entity_id'=>$id,
            'old_values_json'=>$old ? json_encode((array)$old) : null,
            'new_values_json'=>$new ? json_encode($new) : null,
            'ip_address'=>$request->ip(),
            'user_agent'=>substr((string)$request->userAgent(),0,2000),
            'created_at'=>now(),
            'updated_at'=>now(),
        ]);
    }
}
