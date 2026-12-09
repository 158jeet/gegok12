<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;

class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        [$roles,$institutionIds] = $this->scopedContext($request, ['PRINCIPAL','ACCOUNTS','HR']);

        $runs=DB::table('tagore_payroll_runs')->whereIn('institution_id',$institutionIds)->orderByDesc('month')->orderByDesc('id')->limit(100)->get();
        $institutions=DB::table('tagore_institutions')->whereIn('id',$institutionIds)->where('status','active')->orderBy('display_name')->get(['id','display_name']);
        $employees=DB::table('users')->whereIn('school_id',DB::table('tagore_institutions')->whereIn('id',$institutionIds)->pluck('school_id'))
            ->whereIn('usergroup_id',[5,8,10,11,12,13])->where('status','active')->whereNull('deleted_at')->orderBy('name')->limit(500)->get(['id','name','email']);
        $policies=DB::table('tagore_payroll_policies')->whereIn('institution_id',$institutionIds)->orderByDesc('effective_from')->orderByDesc('id')->limit(100)->get();
        return view('tagore.payroll.index',compact('runs','institutions','employees','institutionIds','policies','roles'));
    }

    public function generate(Request $request, PayrollService $service)
    {
        [$roles,$institutionIds] = $this->scopedContext($request, ['PRINCIPAL','ACCOUNTS','HR']);
        $data=$request->validate([
            'institution_id'=>['required','integer'],
            'month'=>['required','date_format:Y-m'],
            'employees_json'=>['required','json'],
        ]);
        abort_unless(in_array((int)$data['institution_id'],$institutionIds,true),403);
        $employees=json_decode($data['employees_json'],true);
        abort_unless(is_array($employees),422,'Employees JSON must be an array.');
        $employees=Validator::make(['employees'=>$employees],[
            'employees'=>['required','array','min:1','max:1000'],
            'employees.*.employee_id'=>['required','integer','distinct'],
            'employees.*.basic_salary'=>['required','numeric','min:0'],
            'employees.*.allowances'=>['nullable','array'],
            'employees.*.allowances.*'=>['numeric','min:0'],
            'employees.*.pf_rate'=>['nullable','numeric','min:0','max:100'],
            'employees.*.esi_rate'=>['nullable','numeric','min:0','max:100'],
            'employees.*.tds'=>['nullable','numeric','min:0'],
            'employees.*.other_deductions'=>['nullable','numeric','min:0'],
            'employees.*.attendance_proration'=>['nullable','boolean'],
        ])->validate()['employees'];
        $runId=$service->generate((int)$data['institution_id'],$data['month'],$employees,(int)$request->user()->id);
        return back()->with('success','Payroll generated successfully (#'.$runId.').');
    }

    public function savePolicy(Request $request)
    {
        [$roles, $institutionIds] = $this->scopedContext($request, ['ACCOUNTS', 'HR']);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'effective_from' => ['required', 'date'],
            'pf_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pf_wage_cap' => ['required', 'numeric', 'min:0'],
            'esi_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'esi_wage_limit' => ['required', 'numeric', 'min:0'],
            'attendance_proration_default' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);

        $existing = DB::table('tagore_payroll_policies')->where('institution_id', $data['institution_id'])
            ->whereDate('effective_from', $data['effective_from'])->first();
        if ($existing) {
            abort_unless($existing->status === 'draft' && (int) $existing->created_by === (int) $request->user()->id, 409,
                'A policy already exists for this effective date. Only its original preparer can edit a draft.');
            DB::table('tagore_payroll_policies')->where('id', $existing->id)->update([
                'pf_rate' => $data['pf_rate'], 'pf_wage_cap' => $data['pf_wage_cap'],
                'esi_rate' => $data['esi_rate'], 'esi_wage_limit' => $data['esi_wage_limit'],
                'attendance_proration_default' => (bool) ($data['attendance_proration_default'] ?? false),
                'notes' => $data['notes'] ?? null, 'updated_at' => now(),
            ]);
            $policyId = (int) $existing->id;
        } else {
            $policyId = DB::table('tagore_payroll_policies')->insertGetId([
                'institution_id' => $data['institution_id'], 'effective_from' => $data['effective_from'],
                'pf_rate' => $data['pf_rate'], 'pf_wage_cap' => $data['pf_wage_cap'],
                'esi_rate' => $data['esi_rate'], 'esi_wage_limit' => $data['esi_wage_limit'],
                'attendance_proration_default' => (bool) ($data['attendance_proration_default'] ?? false),
                'status' => 'draft', 'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'Payroll policy draft saved (#'.$policyId.'). A different Owner / Accounts approver must approve it before payroll generation uses it.');
    }

    public function approvePolicy(Request $request, int $policyId)
    {
        [$roles, $institutionIds] = $this->scopedContext($request, ['ACCOUNTS']);
        DB::transaction(function () use ($request, $policyId, $institutionIds) {
            $policy = DB::table('tagore_payroll_policies')->where('id', $policyId)
                ->whereIn('institution_id', $institutionIds)->lockForUpdate()->first();
            abort_unless($policy, 404);
            abort_unless($policy->status === 'draft', 409, 'Only draft payroll policies can be approved.');
            abort_if((int) $policy->created_by === (int) $request->user()->id, 403, 'A payroll policy preparer cannot approve their own policy.');
            DB::table('tagore_payroll_policies')->where('id', $policyId)->update([
                'status' => 'approved', 'approved_by' => $request->user()->id,
                'approved_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Payroll policy approved. It will apply to payroll months on or after its effective date.');
    }

    public function approve(Request $request,int $runId,PayrollService $service)
    {
        [$roles,$institutionIds]=$this->scopedContext($request, ['PRINCIPAL','ACCOUNTS']);
        $run=DB::table('tagore_payroll_runs')->where('id',$runId)->first();
        abort_unless($run && in_array((int)$run->institution_id,$institutionIds,true),404);
        $service->approve($runId,(int)$request->user()->id);
        return back()->with('success','Payroll approved.');
    }

    public function markPaid(Request $request,int $runId,PayrollService $service)
    {
        [$roles,$institutionIds]=$this->scopedContext($request, ['ACCOUNTS']);
        $run=DB::table('tagore_payroll_runs')->where('id',$runId)->first();
        abort_unless($run && in_array((int)$run->institution_id,$institutionIds,true),404);
        $service->markPaid($runId);
        return back()->with('success','Payroll marked paid.');
    }

    public function close(Request $request, int $runId, PayrollService $service)
    {
        [$roles, $institutionIds] = $this->scopedContext($request, ['ACCOUNTS']);
        $run = DB::table('tagore_payroll_runs')->where('id', $runId)->first();
        abort_unless($run && in_array((int) $run->institution_id, $institutionIds, true), 404);
        $service->close($runId, (int) $request->user()->id);
        return back()->with('success', 'Payroll run closed and locked against further edits.');
    }

    public function payslip(Request $request,int $itemId)
    {
        [$roles,$institutionIds]=$this->scopedContext($request, ['PRINCIPAL','ACCOUNTS','HR']);
        $item=DB::table('tagore_payroll_items as pi')->join('tagore_payroll_runs as r','r.id','=','pi.payroll_run_id')->join('users as u','u.id','=','pi.employee_id')
            ->where('pi.id',$itemId)->whereIn('r.institution_id',$institutionIds)->first(['pi.*','r.month','r.status as run_status','u.name as employee_name','u.email']);
        abort_unless($item,404);
        return Pdf::loadView('tagore.payroll.payslip',['item'=>$item])->download(($item->payslip_no ?: 'payslip-'.$itemId).'.pdf');
    }

    public function myPayslips(Request $request): View
    {
        $items = DB::table('tagore_payroll_items as pi')
            ->join('tagore_payroll_runs as r', 'r.id', '=', 'pi.payroll_run_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'r.institution_id')
            ->where('pi.employee_id', $request->user()->id)
            ->whereIn('r.status', ['approved', 'paid', 'closed'])
            ->orderByDesc('r.month')->orderByDesc('pi.id')
            ->get(['pi.*', 'r.month', 'r.status as run_status', 'i.display_name as institution_name']);
        return view('tagore.payroll.my-payslips', compact('items'));
    }

    public function myPayslip(Request $request, int $itemId)
    {
        $item = DB::table('tagore_payroll_items as pi')
            ->join('tagore_payroll_runs as r', 'r.id', '=', 'pi.payroll_run_id')
            ->join('users as u', 'u.id', '=', 'pi.employee_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'r.institution_id')
            ->where('pi.id', $itemId)->where('pi.employee_id', $request->user()->id)
            ->whereIn('r.status', ['approved', 'paid', 'closed'])
            ->first(['pi.*', 'r.month', 'r.status as run_status', 'u.name as employee_name', 'u.email', 'i.display_name as institution_name']);
        abort_unless($item, 404);
        return Pdf::loadView('tagore.payroll.payslip', ['item' => $item])
            ->download(($item->payslip_no ?: 'payslip-'.$itemId).'.pdf');
    }

    private function scopedContext(Request $request, array $allowedRoles): array
    {
        $userId = (int) $request->user()->id;
        $assignments = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()));
        $roles = (clone $assignments)->pluck('r.code')->unique()->values();
        $globalOwner = (clone $assignments)->whereNull('ur.institution_id')->where('r.code', 'OWNER')->exists();
        $globalAccounts = (clone $assignments)->whereNull('ur.institution_id')->where('r.code', 'ACCOUNTS')->exists();
        abort_unless($globalOwner || $globalAccounts || $roles->intersect($allowedRoles)->isNotEmpty(), 403);

        if ($globalOwner || $globalAccounts) {
            $institutionIds = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            return [$roles, $institutionIds];
        }

        $activeInstitutionIds = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id');
        $institutionIds = (clone $assignments)->whereIn('r.code', $allowedRoles)->whereNotNull('ur.institution_id')
            ->whereIn('ur.institution_id', $activeInstitutionIds)
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $institutionIds];
    }

    private function context(Request $request): array
    {
        $userId=(int)$request->user()->id;
        $roles=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')->where('ur.user_id',$userId)->where('ur.status','active')
            ->where(fn($query)=>$query->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($query)=>$query->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique()->values();
        $institutionIds=$roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty()
            ? DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($id)=>(int)$id)->all()
            : DB::table('tagore_user_roles as ur')->where('ur.user_id',$userId)->where('ur.status','active')->whereNotNull('ur.institution_id')->whereIn('ur.institution_id', DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id'))
                ->where(fn($query)=>$query->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
                ->where(fn($query)=>$query->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
                ->pluck('ur.institution_id')->map(fn($id)=>(int)$id)->unique()->values()->all();
        return [$roles,$institutionIds];
    }
}
