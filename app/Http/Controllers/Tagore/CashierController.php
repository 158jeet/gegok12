<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Events\SinglePushEvent;
use App\Services\Tagore\FeeService;
use App\Services\Tagore\FeeReceiptMailer;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashierController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        $filters = $this->filters($request);
        $todayStart = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $collectorUserId = $this->cashierOnly($roles) ? (int) $request->user()->id : null;
        $approvedRefundTotals=DB::table('tagore_payment_refund_requests')->where('status','approved')
            ->groupBy('payment_id')->selectRaw('payment_id, SUM(amount) as refunded_amount');
        $payments = DB::table('tagore_payments as p')
            ->leftJoinSub($approvedRefundTotals,'refund_totals',fn($join)=>$join->on('refund_totals.payment_id','=','p.id'))
            ->whereIn('p.institution_id', $institutionIds)
            ->whereIn('p.status', ['success','partially_refunded']);
        if ($collectorUserId) $this->restrictToCollector($payments, $collectorUserId);
        $today = (clone $payments)->where('p.paid_at', '>=', $todayStart)->where('p.paid_at', '<', $todayStart->copy()->addDay());
        $month = (clone $payments)->where('p.paid_at', '>=', $monthStart)->where('p.paid_at', '<=', now());

        $summary = [
            'today_total' => round((float) (clone $today)->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount,0)')), 2),
            'today_count' => (clone $today)->count(),
            'month_total' => round((float) (clone $month)->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount,0)')), 2),
            'month_count' => (clone $month)->count(),
            'outstanding' => round((float) DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->sum('outstanding_amount'), 2),
            'students_with_dues' => DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->where('outstanding_amount', '>', 0)->distinct()->count('student_id'),
        ];

        $modeTotals = (clone $today)->select('p.payment_mode')
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(p.amount - COALESCE(refund_totals.refunded_amount,0)),0) as amount')
            ->groupBy('p.payment_mode')->orderByDesc('amount')->get();

        $transactions = $this->filteredPayments($institutionIds, $filters, $collectorUserId)
            ->orderByDesc('p.paid_at')->orderByDesc('p.id')->paginate(25)->withQueryString();
        $refundRequests=DB::table('tagore_payment_refund_requests as rr')
            ->join('tagore_payments as p','p.id','=','rr.payment_id')
            ->join('users as s','s.id','=','p.student_id')
            ->join('users as requester','requester.id','=','rr.requested_by')
            ->whereIn('rr.institution_id',$institutionIds)
            ->when($this->cashierOnly($roles),fn($query)=>$query->where('rr.requested_by',$request->user()->id))
            ->orderByRaw("CASE WHEN rr.status='pending' THEN 0 ELSE 1 END")
            ->orderByDesc('rr.created_at')->limit(60)
            ->get(['rr.*','p.receipt_no','p.amount as payment_amount','p.payment_mode','s.name as student_name','requester.name as requester_name']);

        $dueQuery = DB::table('tagore_fee_obligations as o')
            ->join('users as u', 'u.id', '=', 'o.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'o.institution_id')
            ->leftJoin('student_academics as sa', function ($join) {
                $join->on('sa.user_id', '=', 'u.id')->on('sa.school_id', '=', 'u.school_id')->whereNull('sa.deleted_at');
            })
            ->leftJoin('standards_link as sl', 'sl.id', '=', 'sa.standardLink_id')
            ->leftJoin('standards as st', 'st.id', '=', 'sl.standard_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
            ->whereIn('o.institution_id', $institutionIds)
            ->where('o.outstanding_amount', '>', 0)->whereNull('u.deleted_at')
            ->where(function ($query) {
                $query->whereNull('sa.id')->orWhereRaw('sa.id = (select max(sa_latest.id) from student_academics as sa_latest where sa_latest.user_id = u.id and sa_latest.school_id = u.school_id and sa_latest.deleted_at is null)');
            });
        if ($filters['class_id'] !== '') $dueQuery->where('st.id', (int) $filters['class_id']);
        if ($filters['section_id'] !== '') $dueQuery->where('sec.id', (int) $filters['section_id']);
        if ($filters['q'] !== '') {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $dueQuery->where(function ($query) use ($needle) {
                $query->where('u.name', 'like', $needle)
                    ->orWhere('u.registration_number', 'like', $needle)
                    ->orWhere('u.id', 'like', $needle);
            });
        }
        $dueStudents = $dueQuery->groupBy('u.id', 'u.name', 'u.registration_number', 'i.id', 'i.display_name', 'st.name', 'sec.name')
            ->selectRaw('u.id as student_id, u.name as student_name, u.registration_number, i.id as institution_id, i.display_name as institution, st.name as class_name, sec.name as section_name, SUM(o.outstanding_amount) as outstanding')
            ->orderByDesc('outstanding')->orderBy('u.name')->limit(40)->get();

        $classOptions = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')->join('standards_link as sl', 'sl.id', '=', 'sa.standardLink_id')
            ->join('standards as st', 'st.id', '=', 'sl.standard_id')->whereIn('i.id', $institutionIds)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->whereRaw('sa.id = (select max(sa_latest.id) from student_academics as sa_latest where sa_latest.user_id = u.id and sa_latest.school_id = u.school_id and sa_latest.deleted_at is null)')
            ->select('st.id', 'st.name')->distinct()->orderBy('st.name')->get();
        $sectionOptions = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')->join('standards_link as sl', 'sl.id', '=', 'sa.standardLink_id')
            ->join('sections as sec', 'sec.id', '=', 'sl.section_id')->whereIn('i.id', $institutionIds)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->whereRaw('sa.id = (select max(sa_latest.id) from student_academics as sa_latest where sa_latest.user_id = u.id and sa_latest.school_id = u.school_id and sa_latest.deleted_at is null)')
            ->select('sec.id', 'sec.name')->distinct()->orderBy('sec.name')->get();
        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->orderBy('display_name')->get(['id', 'display_name']);
        $activeShift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)->where('status', 'open')->first();
        $shiftModeTotals = $activeShift
            ? DB::table('tagore_payments as p')->leftJoinSub(
                DB::table('tagore_payment_refund_requests')->where('status','approved')->groupBy('payment_id')->selectRaw('payment_id,SUM(amount) as refunded_amount'),
                'refund_totals',fn($join)=>$join->on('refund_totals.payment_id','=','p.id'))
                ->where('p.cashier_shift_id', $activeShift->id)->whereIn('p.status', ['success','partially_refunded'])
                ->whereIn('p.payment_mode', ['upi', 'card', 'cheque', 'bank_transfer', 'other'])
                ->select('p.payment_mode')->selectRaw('COUNT(*) as transactions, COALESCE(SUM(p.amount - COALESCE(refund_totals.refunded_amount,0)),0) as amount')
                ->groupBy('p.payment_mode')->get()
            : collect();
        $recentShifts = DB::table('tagore_cashier_shifts as s')
            ->join('tagore_institutions as i', 'i.id', '=', 's.institution_id')
            ->where('s.cashier_user_id', $request->user()->id)->orderByDesc('s.opened_at')->limit(10)
            ->get(['s.*', 'i.display_name as institution_name']);

        return view('tagore.cashier.index', compact('roles', 'filters', 'summary', 'modeTotals', 'transactions', 'refundRequests', 'dueStudents', 'classOptions', 'sectionOptions', 'institutions', 'activeShift', 'shiftModeTotals', 'recentShifts'));
    }

    public function family(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->intersect(['OWNER', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.collect');

        $search = trim((string) $request->query('q', ''));
        $activeShift = DB::table('tagore_cashier_shifts')
            ->where('cashier_user_id', $request->user()->id)->where('status', 'open')->first();
        $rows = collect();
        if (mb_strlen($search) >= 2) {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $query = DB::table('tagore_parent_students as ps')
                ->join('users as p', 'p.id', '=', 'ps.parent_user_id')
                ->join('users as s', 's.id', '=', 'ps.student_id')
                ->join('tagore_institutions as i', 'i.school_id', '=', 's.school_id')
                ->join('tagore_fee_obligations as o', function ($join) {
                    $join->on('o.student_id', '=', 's.id')->on('o.institution_id', '=', 'i.id');
                })
                ->where('ps.status', 'active')->where('p.usergroup_id', 7)->where('p.status', 'active')
                ->where('s.usergroup_id', 6)->where('s.status', 'active')
                ->whereNull('p.deleted_at')->whereNull('s.deleted_at')
                ->where('i.status', 'active')->whereNull('i.deleted_at')
                ->where('o.outstanding_amount', '>', 0)->whereIn('i.id', $institutionIds)
                ->where(function ($filter) use ($needle) {
                    $filter->where('p.name', 'like', $needle)
                        ->orWhere('p.mobile_no', 'like', $needle)
                        ->orWhere('p.email', 'like', $needle)
                        ->orWhere('s.name', 'like', $needle)
                        ->orWhere('s.registration_number', 'like', $needle);
                });
            if ($this->cashierOnly($roles) && $activeShift) {
                $query->where('i.id', (int) $activeShift->institution_id);
            }
            $rows = $query->orderBy('p.name')->orderBy('s.name')->orderBy('o.due_date')
                ->limit(200)->get([
                    'p.id as parent_user_id', 'p.name as parent_name', 'p.mobile_no as parent_phone',
                    's.id as student_id', 's.name as student_name', 's.registration_number',
                    'i.id as institution_id', 'i.display_name as institution_name',
                    'o.id as fee_obligation_id', 'o.due_date', 'o.net_amount', 'o.paid_amount', 'o.outstanding_amount',
                ]);
        }
        $familyParents = $rows->groupBy('parent_user_id');
        $obligationIds = $rows->pluck('fee_obligation_id')->map(fn ($id) => (int) $id)->all();
        $installments = $obligationIds
            ? DB::table('tagore_fee_installments')->whereIn('fee_obligation_id', $obligationIds)
                ->where('outstanding_amount', '>', 0)->orderBy('due_date')->get()->groupBy('fee_obligation_id')
            : collect();

        return view('tagore.cashier.family', compact('search', 'familyParents', 'installments', 'activeShift'));
    }

    public function familyCollect(Request $request, FeeService $feeService, FeeReceiptMailer $receiptMailer)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->intersect(['OWNER', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.collect');

        $data = $request->validate([
            'parent_user_id' => ['required', 'integer'],
            'payment_mode' => ['required', 'in:cash,upi,card,cheque,bank_transfer,other'],
            'reference_number' => ['nullable', 'string', 'max:160'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.selected' => ['nullable', 'in:1'],
            'allocations.*.fee_obligation_id' => ['required', 'integer'],
            'allocations.*.student_id' => ['required', 'integer'],
            'allocations.*.institution_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
            'allocations.*.fee_installment_id' => ['nullable', 'integer'],
        ]);
        $parent = DB::table('users')->where('id', (int) $data['parent_user_id'])
            ->where('usergroup_id', 7)->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($parent, 404, 'Active parent account not found.');

        $selected = collect($data['allocations'])->filter(fn ($row) => (string) ($row['selected'] ?? '') === '1')->values();
        abort_if($selected->isEmpty(), 422, 'Select at least one child fee obligation to collect.');

        $paymentIds = DB::transaction(function () use ($request, $data, $parent, $selected, $institutionIds, $roles, $feeService) {
            $groups = [];
            $obligationTotals = [];
            $installmentTotals = [];
            foreach ($selected as $line) {
                $studentId = (int) $line['student_id'];
                $institutionId = (int) $line['institution_id'];
                $obligationId = (int) $line['fee_obligation_id'];
                abort_unless(in_array($institutionId, $institutionIds, true), 403);
                abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
                    ->where('student_id', $studentId)->where('status', 'active')->exists(), 403, 'This child is not actively linked to the selected parent.');

                $obligation = DB::table('tagore_fee_obligations')->where('id', $obligationId)
                    ->where('student_id', $studentId)->where('institution_id', $institutionId)->lockForUpdate()->first();
                abort_unless($obligation && (float) $obligation->outstanding_amount > 0, 422, 'A selected fee obligation is no longer outstanding.');
                $amount = round((float) $line['amount'], 2);
                $obligationTotals[$obligationId] = round(($obligationTotals[$obligationId] ?? 0) + $amount, 2);
                abort_if($amount <= 0 || $obligationTotals[$obligationId] > (float) $obligation->outstanding_amount + 0.009, 422, 'Combined family allocations exceed this fee obligation balance.');

                $installmentId = empty($line['fee_installment_id']) ? null : (int) $line['fee_installment_id'];
                if ($installmentId !== null) {
                    $installment = DB::table('tagore_fee_installments')->where('id', $installmentId)
                        ->where('fee_obligation_id', $obligationId)->lockForUpdate()->first();
                    abort_unless($installment && (float) $installment->outstanding_amount > 0, 422, 'The selected installment is no longer outstanding.');
                    $installmentTotals[$installmentId] = round(($installmentTotals[$installmentId] ?? 0) + $amount, 2);
                    abort_if($installmentTotals[$installmentId] > (float) $installment->outstanding_amount + 0.009, 422, 'Combined allocations exceed the selected installment balance.');
                }

                $key = $studentId . ':' . $institutionId;
                $groups[$key] ??= ['student_id' => $studentId, 'institution_id' => $institutionId, 'allocations' => []];
                $groups[$key]['allocations'][] = [
                    'fee_obligation_id' => $obligationId,
                    'fee_installment_id' => $installmentId,
                    'amount' => $amount,
                ];
            }

            $ids = [];
            foreach ($groups as $group) {
                $shiftId = null;
                if ($this->cashierOnly($roles)) {
                    $shift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)
                        ->where('institution_id', $group['institution_id'])->where('status', 'open')->lockForUpdate()->first();
                    abort_unless($shift, 409, 'Open a cashier shift for each institution before collecting family fees.');
                    $shiftId = (int) $shift->id;
                }
                $amount = round(collect($group['allocations'])->sum('amount'), 2);
                $ids[] = $feeService->recordOfflinePayment(
                    $group['student_id'], $group['institution_id'], $amount, (int) $parent->id,
                    (int) $request->user()->id, $data['reference_number'] ?? null,
                    $group['allocations'], $data['payment_mode'], $shiftId
                );
            }

            DB::table('tagore_audit_events')->insert([
                'user_id' => $request->user()->id,
                'institution_id' => (int) $groups[array_key_first($groups)]['institution_id'],
                'action' => 'FAMILY_COUNTER_CHECKOUT_RECORDED',
                'entity_type' => 'users',
                'entity_id' => (int) $parent->id,
                'old_values_json' => null,
                'new_values_json' => json_encode(['payment_ids' => $ids, 'child_count' => count($groups), 'payment_mode' => $data['payment_mode']]),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $ids;
        });

        foreach ($paymentIds as $paymentId) {
            try {
                $receiptMailer->send((int) $paymentId);
            } catch (\Throwable $exception) {
                Log::warning('Family counter payment posted but receipt email could not be sent.', [
                    'payment_id' => $paymentId,
                    'parent_user_id' => $parent->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return redirect()->route('tagore.cashier.family', ['q' => $parent->name])
            ->with('success', count($paymentIds) . ' child payment receipt(s) issued in one family checkout.');
    }


    public function requestRefund(Request $request, int $paymentId)
    {
        [$roles,$institutionIds]=$this->scope($request);
        abort_unless($roles->intersect(['OWNER','ACCOUNTS','CASHIER'])->isNotEmpty(),403);
        if($this->cashierOnly($roles)) $this->assertCashierPermission($request,'fee.collect');
        $data=$request->validate([
            'amount'=>['required','numeric','min:0.01'],
            'reason'=>['required','string','max:2000'],
        ]);
        $requestId=DB::transaction(function()use($request,$roles,$institutionIds,$paymentId,$data){
            $payment=DB::table('tagore_payments')->where('id',$paymentId)->lockForUpdate()->first();
            abort_unless($payment && in_array((int)$payment->institution_id,$institutionIds,true),404);
            abort_unless($payment->gateway==='offline' && in_array($payment->status,['success','partially_refunded'],true),422,
                'Only successfully posted offline counter payments can enter the manual refund approval workflow.');
            $allocated=round((float)DB::table('tagore_payment_allocations')->where('payment_id',$paymentId)->sum('amount'),2);
            abort_unless(abs($allocated-(float)$payment->amount)<=0.009,409,'Payment allocations do not reconcile to the receipt amount. Resolve the ledger mismatch before refunding.');
            $reserved=(float)DB::table('tagore_payment_refund_requests')->where('payment_id',$paymentId)
                ->whereIn('status',['pending','approved'])->sum('amount');
            $available=round((float)$payment->amount-$reserved,2);
            $amount=round((float)$data['amount'],2);
            abort_if($amount<=0 || $amount>$available+0.009,422,'Refund amount exceeds the unrefunded receipt balance.');
            $id=DB::table('tagore_payment_refund_requests')->insertGetId([
                'payment_id'=>$paymentId,'institution_id'=>$payment->institution_id,'amount'=>$amount,
                'reason'=>trim($data['reason']),'status'=>'pending','requested_by'=>$request->user()->id,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('tagore_audit_events')->insert([
                'user_id'=>$request->user()->id,'institution_id'=>$payment->institution_id,
                'action'=>'PAYMENT_REFUND_REQUESTED','entity_type'=>'tagore_payment_refund_requests','entity_id'=>$id,
                'old_values_json'=>null,'new_values_json'=>json_encode(['payment_id'=>$paymentId,'amount'=>$amount,'reason'=>$data['reason']]),
                'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,1000),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            return $id;
        },3);
        return back()->with('success','Refund / void request #'.$requestId.' submitted for independent Accounts / Owner approval.');
    }

    public function decideRefund(Request $request, int $refundRequestId, FeeService $feeService)
    {
        [$roles,$institutionIds]=$this->scope($request);
        abort_unless($roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty(),403);
        $data=$request->validate([
            'decision'=>['required','in:approved,rejected'],
            'refund_reference'=>['required_if:decision,approved','nullable','string','max:160'],
            'refund_date'=>['required_if:decision,approved','nullable','date','before_or_equal:today'],
            'decision_notes'=>['nullable','string','max:2000'],
        ]);
        $decision=DB::transaction(function()use($request,$roles,$institutionIds,$refundRequestId,$data,$feeService){
            $refund=DB::table('tagore_payment_refund_requests')->where('id',$refundRequestId)->lockForUpdate()->first();
            abort_unless($refund && in_array((int)$refund->institution_id,$institutionIds,true),404);
            abort_unless($refund->status==='pending',409,'This refund request has already been decided.');
            abort_if((int)$refund->requested_by===(int)$request->user()->id,403,'The requester cannot approve their own refund.');
            $payment=DB::table('tagore_payments')->where('id',$refund->payment_id)->lockForUpdate()->first();
            abort_unless($payment && $payment->gateway==='offline'
                && in_array($payment->status,['success','partially_refunded'],true),409,
                'The original offline payment is no longer eligible for manual refund.');
            if($data['decision']==='rejected'){
                DB::table('tagore_payment_refund_requests')->where('id',$refundRequestId)->update([
                    'status'=>'rejected','decided_by'=>$request->user()->id,
                    'decision_notes'=>$data['decision_notes']??null,'decided_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('tagore_audit_events')->insert([
                    'user_id'=>$request->user()->id,'institution_id'=>$refund->institution_id,
                    'action'=>'PAYMENT_REFUND_REJECTED','entity_type'=>'tagore_payment_refund_requests','entity_id'=>$refundRequestId,
                    'old_values_json'=>json_encode(['status'=>'pending']),
                    'new_values_json'=>json_encode(['status'=>'rejected','notes'=>$data['decision_notes']??null]),
                    'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,1000),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                return 'rejected';
            }

            $approvedBefore=(float)DB::table('tagore_payment_refund_requests')->where('payment_id',$payment->id)
                ->where('status','approved')->sum('amount');
            abort_if($approvedBefore+(float)$refund->amount>(float)$payment->amount+0.009,409,'Approved refunds would exceed the original receipt amount.');
            $allocations=DB::table('tagore_payment_allocations')->where('payment_id',$payment->id)
                ->orderBy('id')->lockForUpdate()->get();
            $remaining=(float)$refund->amount;
            foreach($allocations as $allocation){
                if($remaining<=0.009) break;
                $already=(float)DB::table('tagore_payment_refund_allocations')->where('payment_allocation_id',$allocation->id)->sum('amount');
                $available=max(0,round((float)$allocation->amount-$already,2));
                if($available<=0) continue;
                $take=min($remaining,$available);
                DB::table('tagore_payment_refund_allocations')->insert([
                    'refund_request_id'=>$refundRequestId,'payment_allocation_id'=>$allocation->id,
                    'fee_obligation_id'=>$allocation->fee_obligation_id,
                    'fee_obligation_item_id'=>$allocation->fee_obligation_item_id,
                    'fee_installment_id'=>$allocation->fee_installment_id,
                    'amount'=>round($take,2),'created_at'=>now(),
                ]);
                $obligation=DB::table('tagore_fee_obligations')->where('id',$allocation->fee_obligation_id)->lockForUpdate()->first();
                abort_unless($obligation,409,'A fee obligation linked to this receipt no longer exists.');
                $paid=max(0,round((float)$obligation->paid_amount-$take,2));
                $outstanding=min((float)$obligation->net_amount,max(0,round((float)$obligation->net_amount-$paid,2)));
                DB::table('tagore_fee_obligations')->where('id',$obligation->id)->update([
                    'paid_amount'=>$paid,'outstanding_amount'=>$outstanding,
                    'status'=>$outstanding<=0.009?'paid':($paid>0?'partial':'pending'),'updated_at'=>now(),
                ]);
                if($allocation->fee_obligation_item_id){
                    $item=DB::table('tagore_fee_obligation_items')->where('id',$allocation->fee_obligation_item_id)->lockForUpdate()->first();
                    if($item){
                        $itemPaid=max(0,round((float)$item->paid_amount-$take,2));
                        $itemOutstanding=max(0,round((float)$item->net_amount-$itemPaid,2));
                        DB::table('tagore_fee_obligation_items')->where('id',$item->id)->update([
                            'paid_amount'=>$itemPaid,'outstanding_amount'=>$itemOutstanding,'updated_at'=>now(),
                        ]);
                    }
                }
                if($allocation->fee_installment_id) $feeService->refreshInstallmentBalance((int)$allocation->fee_installment_id);
                $remaining=round($remaining-$take,2);
            }
            abort_if($remaining>0.009,409,'The remaining unrefunded allocations are insufficient for this refund.');

            DB::table('tagore_financial_transactions')->insert([
                'institution_id'=>$payment->institution_id,'student_id'=>$payment->student_id,
                'parent_user_id'=>$payment->parent_user_id,'transaction_type'=>'REFUND',
                'reference_type'=>'tagore_payment_refund_request','reference_id'=>$refundRequestId,
                'debit'=>round((float)$refund->amount,2),'credit'=>0,
                'description'=>'Approved offline fee refund: '.$data['refund_reference'],
                'transaction_date'=>now(),'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $totalRefunded=round($approvedBefore+(float)$refund->amount,2);
            $fullyRefunded=$totalRefunded>=(float)$payment->amount-0.009;
            DB::table('tagore_payments')->where('id',$payment->id)->update([
                'status'=>$fullyRefunded?'refunded':'partially_refunded',
                'notes'=>trim((string)($payment->notes??'').' Refund '.$data['refund_reference'].' approved: '.$data['decision_notes']),
                'updated_at'=>now(),
            ]);
            if($payment->cashier_shift_id){
                $originShift=DB::table('tagore_cashier_shifts')->where('id',$payment->cashier_shift_id)->lockForUpdate()->first();
                if($originShift && $originShift->status==='closed'){
                    $note=trim((string)($originShift->variance_note??'').' Post-close refund '.$data['refund_reference'].' for receipt '.$payment->receipt_no.' (₹'.number_format((float)$refund->amount,2).').');
                    DB::table('tagore_cashier_shifts')->where('id',$originShift->id)->update([
                        'review_status'=>'pending_review','variance_note'=>mb_substr($note,0,1000),'updated_at'=>now(),
                    ]);
                    $this->auditShift($request,(int)$originShift->institution_id,'CASHIER_REFUND_AFTER_SHIFT_CLOSE',(int)$originShift->id,[
                        'payment_id'=>(int)$payment->id,'refund_request_id'=>$refundRequestId,'amount'=>(float)$refund->amount,
                        'refund_reference'=>$data['refund_reference'],
                    ]);
                }
            }
            if($fullyRefunded && $payment->payment_order_id){
                DB::table('tagore_payment_orders')->where('id',$payment->payment_order_id)->update(['status'=>'refunded','updated_at'=>now()]);
            }
            if($fullyRefunded && $payment->family_payment_group_id){
                $remainingGroup=DB::table('tagore_payments')->where('family_payment_group_id',$payment->family_payment_group_id)
                    ->where('id','<>',$payment->id)->where('status','<>','refunded')->exists();
                if(!$remainingGroup) DB::table('tagore_family_payment_groups')->where('id',$payment->family_payment_group_id)
                    ->update(['status'=>'refunded','updated_at'=>now()]);
            }
            DB::table('tagore_payment_refund_requests')->where('id',$refundRequestId)->update([
                'status'=>'approved','decided_by'=>$request->user()->id,'decision_notes'=>$data['decision_notes']??null,
                'refund_reference'=>$data['refund_reference'],'refund_date'=>Carbon::parse($data['refund_date'])->toDateString(),
                'decided_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('tagore_audit_events')->insert([
                'user_id'=>$request->user()->id,'institution_id'=>$refund->institution_id,
                'action'=>'PAYMENT_REFUND_APPROVED','entity_type'=>'tagore_payment_refund_requests','entity_id'=>$refundRequestId,
                'old_values_json'=>json_encode(['status'=>'pending']),
                'new_values_json'=>json_encode(['status'=>'approved','amount'=>$refund->amount,'refund_reference'=>$data['refund_reference'],'payment_status'=>$fullyRefunded?'refunded':'partially_refunded']),
                'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,1000),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            return 'approved';
        },3);
        return back()->with('success',$decision==='approved'
            ? 'Refund approved and posted. Fee balances and installment ledgers were reversed with an audit trail.'
            : 'Refund request rejected and the decision was audited.');
    }

    public function sendReminder(Request $request, int $studentId)
    {
        [$roles, $institutionIds] = $this->scope($request);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.remind');

        $student = DB::table('users as u')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
            ->where('u.id', $studentId)->where('u.usergroup_id', 6)
            ->whereNull('u.deleted_at')->whereIn('i.id', $institutionIds)
            ->select('u.id', 'u.name', 'u.school_id', 'i.id as institution_id', 'i.display_name as institution')
            ->first();
        abort_unless($student, 404);

        $outstanding = round((float) DB::table('tagore_fee_obligations')
            ->where('student_id', $studentId)->where('institution_id', $student->institution_id)
            ->where('outstanding_amount', '>', 0)->sum('outstanding_amount'), 2);
        abort_if($outstanding <= 0, 422, 'This student has no outstanding fee balance.');

        $parentIds = DB::table('tagore_parent_students')
            ->where('student_id', $studentId)->where('status', 'active')
            ->pluck('parent_user_id')->unique()->values();
        $parents = DB::table('users')->whereIn('id', $parentIds)
            ->where('usergroup_id', 7)->whereNull('deleted_at')->get(['id']);

        if ($parents->isEmpty()) {
            return back()->with('warning', 'No active parent account is linked to this student. Verify the family link before sending a reminder.');
        }

        $message = 'Fee reminder: ₹' . number_format($outstanding, 2)
            . ' is currently outstanding for ' . $student->name . ' at ' . $student->institution
            . '. Please open the Tagore Parent Portal to review the fee details and payment options.';

        foreach ($parents as $parent) {
            event(new SinglePushEvent([
                'school_id' => $student->school_id,
                'user_id' => $parent->id,
                'message' => $message,
                'type' => 'private message',
            ]));
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => \App\Notifications\NewMessageNotification::class,
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $parent->id,
                'data' => json_encode(['data' => [
                    'title' => 'Fee reminder',
                    'message' => $message,
                    'url' => '/tagore/parent',
                    'channel' => 'push',
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tagore_audit_events')->insert([
            'user_id' => $request->user()->id,
            'institution_id' => $student->institution_id,
            'action' => 'FEE_DUE_REMINDER_SENT',
            'entity_type' => 'users',
            'entity_id' => $studentId,
            'old_values_json' => null,
            'new_values_json' => json_encode([
                'outstanding_amount' => $outstanding,
                'parent_user_ids' => $parents->pluck('id')->all(),
                'channel' => 'parent_app_push',
            ]),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', $parents->count() . ' fee reminder(s) sent to linked parent app account(s).');
    }


    public function openShift(Request $request)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->contains('CASHIER'), 403);
        $this->assertCashierPermission($request, 'cashier.shift.open');
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'opening_float' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'opening_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $institutionIds, true), 403);

        $shiftId = DB::transaction(function () use ($request, $data, $institutionId) {
            $existing = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)
                ->where('active_guard', 1)->lockForUpdate()->first();
            abort_if($existing, 409, 'Close your existing cashier shift before opening another.');
            $id = DB::table('tagore_cashier_shifts')->insertGetId([
                'institution_id' => $institutionId, 'cashier_user_id' => $request->user()->id,
                'opening_float' => round((float) $data['opening_float'], 2),
                'opening_note' => $data['opening_note'] ?? null, 'opened_at' => now(),
                'status' => 'open', 'review_status' => 'not_submitted', 'active_guard' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditShift($request, $institutionId, 'CASHIER_SHIFT_OPENED', $id, ['opening_float' => round((float) $data['opening_float'], 2)]);
            return $id;
        });
        return back()->with('success', 'Cashier shift #' . $shiftId . ' opened. Collections are now enabled.');
    }

    public function closeShift(Request $request, int $shiftId)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->contains('CASHIER'), 403);
        $this->assertCashierPermission($request, 'cashier.shift.close');
        $data = $request->validate([
            'denominations' => ['required', 'array'],
            'denominations.500' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.200' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.100' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.50' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.20' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.10' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.5' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.2' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.1' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'non_cash_actuals' => ['nullable', 'array'],
            'non_cash_actuals.upi' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.card' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.cheque' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.bank_transfer' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.other' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'variance_note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $shiftId, $data, $institutionIds) {
            $shift = DB::table('tagore_cashier_shifts')->where('id', $shiftId)
                ->where('cashier_user_id', $request->user()->id)->whereIn('institution_id', $institutionIds)
                ->lockForUpdate()->first();
            abort_unless($shift && $shift->status === 'open', 404);
            $denominations = array_map('intval', $data['denominations']);
            $actualCash = 0.0;
            foreach ($denominations as $value => $count) $actualCash += ((int) $value) * $count;
            $cashGross = (float) DB::table('tagore_payments')->where('cashier_shift_id', $shiftId)
                ->whereIn('status', ['success','partially_refunded'])->where('payment_mode', 'cash')->sum('amount');
            $cashRefunded = (float) DB::table('tagore_payment_refund_requests as rr')
                ->join('tagore_payments as p','p.id','=','rr.payment_id')
                ->where('p.cashier_shift_id',$shiftId)->where('p.payment_mode','cash')->where('rr.status','approved')->sum('rr.amount');
            $cashCollected = max(0,round($cashGross-$cashRefunded,2));
            $expectedCash = round((float) $shift->opening_float + $cashCollected, 2);
            $actualCash = round($actualCash, 2);
            $variance = round($actualCash - $expectedCash, 2);
            $modeGross = DB::table('tagore_payments')->where('cashier_shift_id', $shiftId)
                ->whereIn('status', ['success','partially_refunded'])->whereIn('payment_mode', ['upi', 'card', 'cheque', 'bank_transfer', 'other'])
                ->select('payment_mode')->selectRaw('COALESCE(SUM(amount),0) as amount')
                ->groupBy('payment_mode')->pluck('amount', 'payment_mode');
            $modeRefunds = DB::table('tagore_payment_refund_requests as rr')
                ->join('tagore_payments as p','p.id','=','rr.payment_id')->where('p.cashier_shift_id',$shiftId)
                ->where('rr.status','approved')->whereIn('p.payment_mode',['upi','card','cheque','bank_transfer','other'])
                ->groupBy('p.payment_mode')->selectRaw('p.payment_mode,COALESCE(SUM(rr.amount),0) as amount')->pluck('amount','payment_mode');
            $paymentModeTotals = $modeGross->map(fn($amount,$mode)=>round(max(0,(float)$amount-(float)($modeRefunds[$mode]??0)),2))->all();
            $paymentModeActuals = [];
            $paymentModeVariances = [];
            foreach (['upi', 'card', 'cheque', 'bank_transfer', 'other'] as $mode) {
                $expectedMode = round((float) ($paymentModeTotals[$mode] ?? 0), 2);
                if ($expectedMode > 0 && !isset($data['non_cash_actuals'][$mode])) {
                    abort(422, 'Enter the statement / terminal total for every non-cash payment mode used in this shift.');
                }
                $actualMode = round((float) ($data['non_cash_actuals'][$mode] ?? 0), 2);
                $paymentModeActuals[$mode] = $actualMode;
                $paymentModeVariances[$mode] = round($actualMode - $expectedMode, 2);
            }
            $hasNonCashVariance = collect($paymentModeVariances)->contains(fn ($amount) => abs((float) $amount) > 0.009);
            abort_if((abs($variance) > 0.009 || $hasNonCashVariance) && trim((string) ($data['variance_note'] ?? '')) === '', 422,
                'A variance explanation is required when counted cash or non-cash settlement totals differ from expected collections.');

            DB::table('tagore_cashier_shifts')->where('id', $shiftId)->update([
                'denominations_json' => json_encode($denominations), 'cash_collected' => round($cashCollected, 2),
                'expected_cash' => $expectedCash, 'actual_cash' => $actualCash, 'cash_variance' => $variance,
                'payment_mode_totals_json' => json_encode($paymentModeTotals),
                'payment_mode_actuals_json' => json_encode($paymentModeActuals),
                'payment_mode_variances_json' => json_encode($paymentModeVariances),
                'variance_note' => $data['variance_note'] ?? null, 'closed_at' => now(),
                'status' => 'closed', 'review_status' => 'pending_review', 'active_guard' => null, 'updated_at' => now(),
            ]);
            $this->auditShift($request, (int) $shift->institution_id, 'CASHIER_SHIFT_CLOSED', $shiftId, [
                'cash_collected' => $cashCollected, 'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash, 'cash_variance' => $variance, 'denominations' => $denominations,
                'payment_mode_totals' => $paymentModeTotals, 'payment_mode_actuals' => $paymentModeActuals,
                'payment_mode_variances' => $paymentModeVariances,
            ]);
        });
        return back()->with('success', 'Shift closed and submitted to Owner / Accounts for review.');
    }

    private function auditShift(Request $request, int $institutionId, string $action, int $shiftId, array $values): void
    {
        DB::table('tagore_audit_events')->insert([
            'user_id' => $request->user()->id, 'institution_id' => $institutionId,
            'action' => $action, 'entity_type' => 'tagore_cashier_shifts', 'entity_id' => $shiftId,
            'old_values_json' => null, 'new_values_json' => json_encode($values),
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$roles, $institutionIds] = $this->scope($request);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'payment.export');

        $filters = $this->filters($request);
        $collectorUserId = $this->cashierOnly($roles) ? (int) $request->user()->id : null;
        $rows = $this->filteredPayments($institutionIds, $filters, $collectorUserId)
            ->orderBy('p.paid_at')->orderBy('p.id')->limit(10000)->get();

        $filename = 'tagore-collection-' . $filters['from'] . '-to-' . $filters['to'] . '.csv';
        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Receipt', 'Student', 'Registration No', 'Institution', 'Payment Date', 'Payment Mode', 'Reference', 'Amount (INR)', 'Status']);
            foreach ($rows as $row) {
                fputcsv($output, [
                    $row->receipt_no, $row->student, $row->registration_number, $row->institution,
                    $row->paid_at, $row->payment_mode, $row->reference_number,
                    number_format((float) $row->amount, 2, '.', ''), $row->status,
                ]);
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredPayments(array $institutionIds, array $filters, ?int $collectorUserId = null)
    {
        $query = DB::table('tagore_payments as p')
            ->join('users as u', 'u.id', '=', 'p.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
            ->whereIn('p.institution_id', $institutionIds)->whereIn('p.status', ['success','partially_refunded'])
            ->whereBetween('p.paid_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ]);
        if ($collectorUserId) $this->restrictToCollector($query, $collectorUserId);
        if ($filters['mode'] !== '') $query->where('p.payment_mode', $filters['mode']);
        if ($filters['q'] !== '') {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $query->where(function ($sub) use ($needle) {
                $sub->where('u.name', 'like', $needle)
                    ->orWhere('u.registration_number', 'like', $needle)
                    ->orWhere('p.receipt_no', 'like', $needle)
                    ->orWhere('p.reference_number', 'like', $needle)
                    ->orWhere('p.id', 'like', $needle);
            });
        }
        return $query->select([
            'p.id', 'p.receipt_no', 'p.amount', 'p.payment_mode', 'p.reference_number', 'p.gateway',
            'p.paid_at', 'p.status', 'u.name as student', 'u.registration_number',
            'i.display_name as institution',
        ]);
    }

    private function assertCashierPermission(Request $request, string $permission): void
    {
        $allowed = DB::table('tagore_user_roles as ur')
            ->join('tagore_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('tagore_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->where('p.code', $permission)->exists();
        abort_unless($allowed, 403);
    }

    private function cashierOnly($roles): bool
    {
        return $roles->contains('CASHIER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS'])->isEmpty();
    }

    private function restrictToCollector($query, int $userId): void
    {
        $query->whereExists(function ($audit) use ($userId) {
            $audit->selectRaw('1')->from('tagore_audit_events as a')
                ->whereColumn('a.entity_id', 'p.id')
                ->where('a.entity_type', 'tagore_payments')
                ->where('a.action', 'FEE_PAYMENT_RECORDED')
                ->where('a.user_id', $userId);
        });
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'mode' => ['nullable', 'in:cash,upi,card,cheque,bank_transfer,other'],
            'q' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'section_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $from = $data['from'] ?? now()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        abort_if(Carbon::parse($to)->lt(Carbon::parse($from)), 422, 'The end date must be on or after the start date.');
        abort_if(Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366, 422, 'Choose a date range of one year or less.');
        return ['from' => $from, 'to' => $to, 'mode' => $data['mode'] ?? '', 'q' => trim($data['q'] ?? ''), 'class_id' => (string) ($data['class_id'] ?? ''), 'section_id' => (string) ($data['section_id'] ?? '')];
    }

    private function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')->where('status', 'active');
        if (!$roles->contains('OWNER')) {
            $institutions->whereIn('id', DB::table('tagore_user_roles')->where('user_id', $userId)
                ->where('status', 'active')->whereNotNull('institution_id')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->pluck('institution_id'));
        }
        return [$roles, $institutions->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }
}
