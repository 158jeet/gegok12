<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParityWorkflowController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles, ['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TEACHER','LIBRARIAN','STUDENT','PARENT']);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)->where('status','active')->whereNull('deleted_at')->orderBy('display_name')->get(['id','display_name','school_id']);
        $schoolIds = $institutions->pluck('school_id')->filter()->unique()->values()->all();
        $books = DB::table('books')->whereIn('school_id',$schoolIds)->orderBy('title')->limit(500)->get(['id','title','book_code','availability']);
        $staffQuery = DB::table('users')->whereIn('school_id',$schoolIds)->where('status','active')->whereNull('deleted_at');
        if ($roles->intersect(['STUDENT','PARENT'])->isNotEmpty()) {
            // Self-service accounts must not receive the institution-wide borrower directory.
            $staffQuery->where('id', $request->user()->id);
        }
        $staff = $staffQuery->orderBy('name')->limit(500)->get(['id','name','school_id']);
        $classes = DB::table('standards_link')->whereIn('school_id',$schoolIds)->where('status',1)->whereNull('deleted_at')->orderBy('id')->get(['id','school_id','standard_id','section_id']);
        $accounts = DB::table('tagore_finance_accounts')->whereIn('institution_id',$ids)->where('status','active')->orderBy('institution_id')->orderBy('code')->get();
        $ledgerBalances = DB::table('tagore_finance_accounts as a')
            ->leftJoin('tagore_finance_journal_lines as l','l.account_id','=','a.id')
            ->leftJoin('tagore_finance_journals as j',function($join){$join->on('j.id','=','l.journal_id')->where('j.status','=','posted');})
            ->whereIn('a.institution_id',$ids)->groupBy('a.id','a.institution_id','a.code','a.name','a.account_type','a.normal_balance','a.opening_balance')
            ->orderBy('a.institution_id')->orderBy('a.code')
            ->selectRaw('a.id,a.institution_id,a.code,a.name,a.account_type,a.normal_balance,a.opening_balance,COALESCE(SUM(CASE WHEN j.id IS NOT NULL THEN l.debit ELSE 0 END),0) as debit_total,COALESCE(SUM(CASE WHEN j.id IS NOT NULL THEN l.credit ELSE 0 END),0) as credit_total')->get();
        $statementSummary=['asset'=>0.0,'liability'=>0.0,'equity'=>0.0,'income'=>0.0,'expense'=>0.0];
        foreach($ledgerBalances as $balance){
            $movement=$balance->normal_balance==='debit'?(float)$balance->debit_total-(float)$balance->credit_total:(float)$balance->credit_total-(float)$balance->debit_total;
            $closing=(float)$balance->opening_balance+$movement;
            if(array_key_exists($balance->account_type??'', $statementSummary)) $statementSummary[$balance->account_type]+=$closing;
        }
        $budgets=DB::table('tagore_finance_budgets as b')->join('tagore_finance_accounts as a','a.id','=','b.account_id')
            ->whereIn('b.institution_id',$ids)->orderByDesc('b.period_start')->limit(100)
            ->get(['b.*','a.code as account_code','a.name as account_name','a.normal_balance']);
        foreach($budgets as $budget){
            $totals=DB::table('tagore_finance_journal_lines as l')->join('tagore_finance_journals as j','j.id','=','l.journal_id')
                ->where('j.institution_id',$budget->institution_id)->where('l.account_id',$budget->account_id)->where('j.status','posted')
                ->whereDate('j.entry_date','>=',$budget->period_start)->whereDate('j.entry_date','<=',$budget->period_end)
                ->selectRaw('COALESCE(SUM(l.debit),0) as debit_total,COALESCE(SUM(l.credit),0) as credit_total')->first();
            $budget->actual_amount=$budget->normal_balance==='debit'?(float)$totals->debit_total-(float)$totals->credit_total:(float)$totals->credit_total-(float)$totals->debit_total;
            $budget->variance=(float)$budget->budget_amount-(float)$budget->actual_amount;
        }
        $currentUserId=(int)$request->user()->id;
        $journals = DB::table('tagore_finance_journals')->whereIn('institution_id',$ids)->orderByDesc('entry_date')->orderByDesc('id')->limit(100)->get();
        $periods = DB::table('tagore_finance_periods')->whereIn('institution_id',$ids)->orderByDesc('starts_on')->limit(50)->get();
        $bankLines = DB::table('tagore_finance_bank_statement_lines as b')->join('tagore_finance_accounts as a','a.id','=','b.account_id')
            ->whereIn('b.institution_id',$ids)->orderByDesc('b.transaction_date')->limit(100)->get(['b.*','a.code as account_code','a.name as account_name']);
        $journalLines = DB::table('tagore_finance_journal_lines as l')->join('tagore_finance_journals as j','j.id','=','l.journal_id')
            ->whereIn('j.institution_id',$ids)->where('j.status','posted')->orderByDesc('j.entry_date')->limit(300)->get(['l.id','l.journal_id','l.account_id','l.debit','l.credit','j.institution_id','j.voucher_no','j.entry_date']);
        $assets = DB::table('tagore_assets')->whereIn('institution_id',$ids)->whereNull('disposed_at')->orderBy('name')->limit(200)->get();
        $maintenance = DB::table('tagore_asset_maintenance')->whereIn('institution_id',$ids)->orderByDesc('service_date')->limit(50)->get();
        $disposals = DB::table('tagore_asset_disposals')->whereIn('institution_id',$ids)->where('status','pending')->orderBy('created_at')->limit(50)->get();
        $stock = DB::table('tagore_hostel_mess_stock_items')->whereIn('institution_id',$ids)->where('status','active')->orderBy('name')->get();
        $stockMovements = DB::table('tagore_hostel_mess_stock_movements')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(50)->get();
        $messVendors=DB::table('tagore_inventory_vendors')->whereIn('institution_id',$ids)->where('status','active')->orderBy('name')->get();
        $messPurchaseOrders=DB::table('tagore_hostel_mess_purchase_orders as po')
            ->join('tagore_inventory_vendors as v','v.id','=','po.vendor_id')
            ->whereIn('po.institution_id',$ids)->orderByDesc('po.id')->limit(100)
            ->get(['po.*','v.name as vendor_name']);
        $messPurchaseOrderLines=DB::table('tagore_hostel_mess_purchase_order_lines as line')
            ->join('tagore_hostel_mess_purchase_orders as po','po.id','=','line.purchase_order_id')
            ->join('tagore_hostel_mess_stock_items as item','item.id','=','line.stock_item_id')
            ->whereIn('po.institution_id',$ids)->whereIn('po.status',['approved','partial'])
            ->orderBy('po.id')->orderBy('line.id')
            ->get(['line.*','po.po_no','po.institution_id','item.name as item_name','item.unit']);
        $messGoodsReceipts=DB::table('tagore_hostel_mess_goods_receipts')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $slots = DB::table('tagore_timetable_slots')->whereIn('institution_id',$ids)->where('status','active')->orderBy('day_of_week')->orderBy('period_no')->limit(200)->get();
        $substitutions = DB::table('tagore_timetable_substitutions as s')->join('users as original','original.id','=','s.original_teacher_id')->join('users as substitute','substitute.id','=','s.substitute_teacher_id')
            ->whereIn('s.institution_id',$ids)->orderByDesc('s.id')->limit(100)->get(['s.*','original.name as original_teacher_name','substitute.name as substitute_teacher_name']);
        $reservationQuery = DB::table('tagore_library_reservations as r')->join('books as b','b.id','=','r.book_id')->join('users as u','u.id','=','r.user_id')
            ->whereIn('r.institution_id',$ids);
        $fineQuery = DB::table('tagore_library_fines as f')->join('users as u','u.id','=','f.user_id')->whereIn('f.institution_id',$ids);
        if($roles->intersect(['STUDENT','PARENT'])->isNotEmpty()){
            $reservationQuery->where('r.user_id',$request->user()->id);
            $fineQuery->where('f.user_id',$request->user()->id);
        }
        $reservations = $reservationQuery->orderByDesc('r.id')->limit(100)->get(['r.*','b.title as book_title','u.name as borrower_name']);
        $fines = $fineQuery->orderByDesc('f.id')->limit(100)->get(['f.*','u.name as borrower_name']);
        return view('tagore.parity-workflows.index', compact('roles','institutions','schoolIds','books','staff','classes','accounts','ledgerBalances','statementSummary','budgets','currentUserId','journals','periods','bankLines','journalLines','assets','maintenance','disposals','stock','stockMovements','messVendors','messPurchaseOrders','messPurchaseOrderLines','messGoodsReceipts','slots','substitutions','reservations','fines'));
    }

    public function financialStatements(Request $request): View
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles, ['OWNER', 'ACCOUNTS']);
        $data = $request->validate([
            'institution_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $institutionId = (int) ($data['institution_id'] ?? ($ids[0] ?? 0));
        abort_unless(in_array($institutionId, $ids, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $institutionId)
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $from = Carbon::parse($data['from'] ?? now()->startOfYear()->toDateString())->toDateString();
        $to = Carbon::parse($data['to'] ?? today()->toDateString())->toDateString();
        abort_if($from > $to, 422, 'Statement start date must be on or before its end date.');

        $periodMovements = DB::table('tagore_finance_journal_lines as l')
            ->join('tagore_finance_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.institution_id', $institutionId)->where('j.status', 'posted')
            ->whereDate('j.entry_date', '>=', $from)->whereDate('j.entry_date', '<=', $to)
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit),0) as debit_total, COALESCE(SUM(l.credit),0) as credit_total')
            ->get()->keyBy('account_id');

        $openingMovements = DB::table('tagore_finance_journal_lines as l')
            ->join('tagore_finance_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.institution_id', $institutionId)->where('j.status', 'posted')
            ->whereDate('j.entry_date', '<', $from)
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit),0) as debit_total, COALESCE(SUM(l.credit),0) as credit_total')
            ->get()->keyBy('account_id');

        $accounts = DB::table('tagore_finance_accounts')->where('institution_id', $institutionId)
            ->where('status', 'active')->orderBy('code')->get();
        $rows = $accounts->map(function ($account) use ($periodMovements, $openingMovements) {
            $period = $periodMovements->get($account->id);
            $before = $openingMovements->get($account->id);
            $periodDebit = (float) ($period->debit_total ?? 0);
            $periodCredit = (float) ($period->credit_total ?? 0);
            $beforeDebit = (float) ($before->debit_total ?? 0);
            $beforeCredit = (float) ($before->credit_total ?? 0);
            $debitNormal = $account->normal_balance === 'debit';
            $opening = (float) $account->opening_balance + ($debitNormal ? $beforeDebit - $beforeCredit : $beforeCredit - $beforeDebit);
            $periodMovement = $debitNormal ? $periodDebit - $periodCredit : $periodCredit - $periodDebit;
            $closing = round($opening + $periodMovement, 2);
            $periodAmount = match ($account->account_type) {
                'income' => round($periodCredit - $periodDebit, 2),
                'expense' => round($periodDebit - $periodCredit, 2),
                default => 0.0,
            };
            $account->period_debit = round($periodDebit, 2);
            $account->period_credit = round($periodCredit, 2);
            $account->opening_balance_at_start = round($opening, 2);
            $account->period_movement = round($periodMovement, 2);
            $account->closing_balance = $closing;
            $account->period_amount = $periodAmount;
            return $account;
        });

        $incomeRows = $rows->where('account_type', 'income')->values();
        $expenseRows = $rows->where('account_type', 'expense')->values();
        $assetRows = $rows->where('account_type', 'asset')->values();
        $liabilityRows = $rows->where('account_type', 'liability')->values();
        $equityRows = $rows->where('account_type', 'equity')->values();
        $incomeTotal = round((float) $incomeRows->sum('period_amount'), 2);
        $expenseTotal = round((float) $expenseRows->sum('period_amount'), 2);
        $netSurplus = round($incomeTotal - $expenseTotal, 2);
        $assetTotal = round((float) $assetRows->sum('closing_balance'), 2);
        $liabilityTotal = round((float) $liabilityRows->sum('closing_balance'), 2);
        $equityTotal = round((float) $equityRows->sum('closing_balance'), 2);
        $equityIncludingSurplus = round($equityTotal + $netSurplus, 2);
        $balanceDifference = round($assetTotal - $liabilityTotal - $equityIncludingSurplus, 2);

        $trialDebit = 0.0;
        $trialCredit = 0.0;
        foreach ($rows as $row) {
            if ($row->closing_balance >= 0) {
                if ($row->normal_balance === 'debit') $trialDebit += $row->closing_balance;
                else $trialCredit += $row->closing_balance;
            } else {
                if ($row->normal_balance === 'debit') $trialCredit += abs($row->closing_balance);
                else $trialDebit += abs($row->closing_balance);
            }
        }
        $cashRows = $assetRows->filter(fn ($row) => preg_match('/cash|bank|petty/i', $row->code.' '.$row->name))->values();
        $cashOpening = round((float) $cashRows->sum('opening_balance_at_start'), 2);
        $cashMovement = round((float) $cashRows->sum('period_movement'), 2);
        $cashClosing = round((float) $cashRows->sum('closing_balance'), 2);
        $cashAccountIds = $cashRows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $cashFlowMovements = DB::table('tagore_finance_journal_lines as l')
            ->join('tagore_finance_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('tagore_finance_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.institution_id', $institutionId)->where('j.status', 'posted')
            ->whereDate('j.entry_date', '>=', $from)->whereDate('j.entry_date', '<=', $to)
            ->whereExists(function ($query) use ($cashAccountIds) {
                $query->selectRaw('1')->from('tagore_finance_journal_lines as cash_line')
                    ->whereColumn('cash_line.journal_id', 'j.id')->whereIn('cash_line.account_id', $cashAccountIds);
            })
            ->whereNotIn('l.account_id', $cashAccountIds)
            ->groupBy('a.cash_flow_activity')
            ->selectRaw("COALESCE(a.cash_flow_activity, 'unclassified') as activity, COALESCE(SUM(l.credit - l.debit), 0) as amount")
            ->get()->keyBy('activity');
        $cashFlowRows = collect(['operating', 'investing', 'financing', 'unclassified'])->mapWithKeys(fn ($activity) => [
            $activity => round((float) ($cashFlowMovements->get($activity)->amount ?? 0), 2),
        ]);
        $cashFlowTotal = round((float) $cashFlowRows->sum(), 2);
        $cashFlowUnclassified = (float) $cashFlowRows->get('unclassified', 0);
        $cashFlowDifference = round($cashMovement - $cashFlowTotal, 2);
        $cashFlowComplete = $cashAccountIds !== [] && abs($cashFlowUnclassified) < 0.01 && abs($cashFlowDifference) < 0.01;
        $cashFlowAccounts = $accounts->filter(fn ($account) => !in_array((int) $account->id, $cashAccountIds, true))->values();

        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')
            ->get(['id', 'display_name']);

        return view('tagore.finance.statements', compact(
            'institution', 'institutions', 'institutionId', 'from', 'to', 'incomeRows', 'expenseRows',
            'assetRows', 'liabilityRows', 'equityRows', 'incomeTotal', 'expenseTotal',
            'netSurplus', 'assetTotal', 'liabilityTotal', 'equityTotal', 'equityIncludingSurplus',
            'balanceDifference', 'trialDebit', 'trialCredit', 'cashRows', 'cashOpening',
            'cashMovement', 'cashClosing', 'cashFlowRows', 'cashFlowTotal', 'cashFlowUnclassified',
            'cashFlowDifference', 'cashFlowComplete', 'cashFlowAccounts'
        ));
    }

    public function storeJournal(Request $request)
    {
        [$roles,$ids] = $this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $data = $request->validate([
            'institution_id'=>'required|integer','entry_date'=>'required|date','voucher_type'=>'required|in:journal,receipt,payment,contra,adjustment',
            'narration'=>'required|string|max:500','lines'=>'required|array|min:2',
            'lines.*.account_id'=>'required|integer','lines.*.debit'=>'required|numeric|min:0',
            'lines.*.credit'=>'required|numeric|min:0','lines.*.line_memo'=>'nullable|string|max:255',
        ]);
        $institutionId=(int)$data['institution_id']; abort_unless(in_array($institutionId,$ids,true),403);
        $debit=0.0; $credit=0.0;
        foreach($data['lines'] as $line){
            $d=round((float)$line['debit'],2); $c=round((float)$line['credit'],2);
            if(($d>0 && $c>0) || ($d<=0 && $c<=0)) throw ValidationException::withMessages(['lines'=>'Each journal line must contain either a debit or a credit, not both.']);
            abort_unless(DB::table('tagore_finance_accounts')->where('id',$line['account_id'])->where('institution_id',$institutionId)->where('status','active')->exists(),422,'A ledger account is outside the selected institution or inactive.');
            $debit += $d; $credit += $c;
        }
        if($debit<=0 || abs($debit-$credit)>0.009) throw ValidationException::withMessages(['lines'=>'The journal must balance: total debit must equal total credit and be greater than zero.']);
        $id=DB::transaction(function() use($data,$institutionId,$request,$debit){
            $voucher='JV-'.$institutionId.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
            $journalId=DB::table('tagore_finance_journals')->insertGetId([
                'institution_id'=>$institutionId,'voucher_no'=>$voucher,'voucher_type'=>$data['voucher_type'],
                'entry_date'=>$data['entry_date'],'narration'=>trim($data['narration']),'status'=>'draft',
                'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($data['lines'] as $line) DB::table('tagore_finance_journal_lines')->insert([
                'journal_id'=>$journalId,'account_id'=>$line['account_id'],'line_memo'=>$line['line_memo']??null,
                'debit'=>round((float)$line['debit'],2),'credit'=>round((float)$line['credit'],2),'created_at'=>now(),'updated_at'=>now(),
            ]);
            return $journalId;
        });
        return back()->with('success','Balanced journal '.$id.' saved as draft. It must be posted by an authorised finance user.');
    }

    public function postJournal(Request $request,int $journalId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        DB::transaction(function() use($journalId,$ids,$request){
            $journal=DB::table('tagore_finance_journals')->where('id',$journalId)->lockForUpdate()->first();
            abort_unless($journal && in_array((int)$journal->institution_id,$ids,true),404);
            abort_unless($journal->status==='draft',422,'Only draft journals can be posted.');
            $this->assertOpenPeriod((int)$journal->institution_id,(string)$journal->entry_date);
            $invalidLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$journalId)->where(function($query){
                $query->where(function($line){$line->where('debit','>',0)->where('credit','>',0);})
                    ->orWhere(function($line){$line->where('debit','<=',0)->where('credit','<=',0);});
            })->count();
            $totals=DB::table('tagore_finance_journal_lines')->where('journal_id',$journalId)
                ->selectRaw('COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')->first();
            if($invalidLines>0 || !$totals || (float)$totals->debit_total<=0 || abs((float)$totals->debit_total-(float)$totals->credit_total)>0.009)
                throw ValidationException::withMessages(['journal'=>'Journal is not balanced; posting was refused.']);
            DB::table('tagore_finance_journals')->where('id',$journalId)->update(['status'=>'posted','posted_by'=>$request->user()->id,'posted_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Journal posted. Posted entries are immutable; use a reversal for corrections.');
    }

    public function reverseJournal(Request $request,int $journalId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $newId=DB::transaction(function() use($journalId,$ids,$request){
            $source=DB::table('tagore_finance_journals')->where('id',$journalId)->lockForUpdate()->first();
            abort_unless($source && in_array((int)$source->institution_id,$ids,true),404);
            abort_unless($source->status==='posted',422,'Only posted journals can be reversed.');
            abort_if(DB::table('tagore_finance_journals')->where('reversal_of',$journalId)->exists(),422,'This journal has already been reversed.');
            $this->assertOpenPeriod((int)$source->institution_id,today()->toDateString());
            $voucher='RV-'.$source->institution_id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
            $id=DB::table('tagore_finance_journals')->insertGetId([
                'institution_id'=>$source->institution_id,'voucher_no'=>$voucher,'voucher_type'=>'adjustment',
                'entry_date'=>today()->toDateString(),'narration'=>'Reversal of '.$source->voucher_no.': '.$source->narration,
                'status'=>'posted','reversal_of'=>$journalId,'created_by'=>$request->user()->id,
                'posted_by'=>$request->user()->id,'posted_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            $lines=DB::table('tagore_finance_journal_lines')->where('journal_id',$journalId)->get();
            foreach($lines as $line) DB::table('tagore_finance_journal_lines')->insert([
                'journal_id'=>$id,'account_id'=>$line->account_id,'line_memo'=>'Reversal: '.$line->line_memo,
                'debit'=>$line->credit,'credit'=>$line->debit,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('tagore_finance_journals')->where('id',$journalId)->update(['status'=>'reversed','updated_at'=>now()]);
            return $id;
        });
        return back()->with('success','Compensating reversal posted as journal '.$newId.'. The original journal remains in the audit history.');
    }

    public function storeBankLine(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['institution_id'=>'required|integer','account_id'=>'required|integer','bank_reference'=>'nullable|string|max:160','transaction_date'=>'required|date','amount'=>'required|numeric|min:0.01','direction'=>'required|in:debit,credit','description'=>'nullable|string|max:500']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_unless(DB::table('tagore_finance_accounts')->where('id',$d['account_id'])->where('institution_id',$d['institution_id'])->exists(),422,'Bank account is outside the selected institution.');
        if(!empty($d['bank_reference'])) abort_if(DB::table('tagore_finance_bank_statement_lines')->where('institution_id',$d['institution_id'])->where('account_id',$d['account_id'])->where('bank_reference',$d['bank_reference'])->exists(),422,'This bank reference is already imported.');
        DB::table('tagore_finance_bank_statement_lines')->insert($d+[
            'status'=>'unmatched','imported_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Bank statement line imported for reconciliation.');
    }

    public function matchBankLine(Request $request,int $bankLineId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['journal_line_id'=>'required|integer']);
        DB::transaction(function()use($bankLineId,$ids,$d,$request){
            $bank=DB::table('tagore_finance_bank_statement_lines')->where('id',$bankLineId)->lockForUpdate()->first();
            abort_unless($bank && in_array((int)$bank->institution_id,$ids,true),404);
            abort_unless($bank->status==='unmatched',422,'Bank statement line is already reconciled.');
            $line=DB::table('tagore_finance_journal_lines as l')->join('tagore_finance_journals as j','j.id','=','l.journal_id')
                ->where('l.id',$d['journal_line_id'])->where('j.institution_id',$bank->institution_id)->where('j.status','posted')
                ->first(['l.*','j.id as journal_id']);
            abort_unless($line,422,'Only a posted journal line in the same institution can be matched.');
            abort_unless((int)$line->account_id===(int)$bank->account_id,422,'Bank statement and journal line must use the same ledger account.');
            $ledgerAmount=$bank->direction==='credit'?(float)$line->debit:(float)$line->credit;
            abort_unless($ledgerAmount>0 && abs($ledgerAmount-(float)$bank->amount)<0.009,422,'Bank amount and ledger direction/value do not match.');
            abort_if(DB::table('tagore_finance_bank_statement_lines')->where('matched_line_id',$line->id)->exists(),422,'This journal line has already been reconciled to another bank line.');
            DB::table('tagore_finance_bank_statement_lines')->where('id',$bankLineId)->update([
                'status'=>'matched','matched_journal_id'=>$line->journal_id,'matched_line_id'=>$line->id,
                'matched_by'=>$request->user()->id,'matched_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Bank statement line matched to a posted ledger entry.');
    }

    public function storeBudget(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate([
            'institution_id'=>'required|integer','account_id'=>'required|integer','fiscal_year'=>'required|string|max:9',
            'period_start'=>'required|date','period_end'=>'required|date|after_or_equal:period_start',
            'budget_amount'=>'required|numeric|min:0.01','notes'=>'nullable|string|max:500',
        ]);
        $institutionId=(int)$d['institution_id']; abort_unless(in_array($institutionId,$ids,true),403);
        abort_unless(DB::table('tagore_finance_accounts')->where('id',$d['account_id'])->where('institution_id',$institutionId)->where('status','active')->exists(),422,'Budget account must be active and belong to the selected institution.');
        $closedOverlap=DB::table('tagore_finance_periods')->where('institution_id',$institutionId)->where('status','closed')
            ->whereDate('starts_on','<=',$d['period_end'])->whereDate('ends_on','>=',$d['period_start'])->exists();
        abort_if($closedOverlap,422,'A budget cannot be created across a closed finance period.');
        abort_if(DB::table('tagore_finance_budgets')->where('institution_id',$institutionId)->where('account_id',$d['account_id'])
            ->whereDate('period_start',$d['period_start'])->whereDate('period_end',$d['period_end'])->exists(),422,'A budget already exists for this account and date range.');
        DB::table('tagore_finance_budgets')->insert([
            'institution_id'=>$institutionId,'account_id'=>$d['account_id'],'fiscal_year'=>trim($d['fiscal_year']),
            'period_start'=>$d['period_start'],'period_end'=>$d['period_end'],'budget_amount'=>round((float)$d['budget_amount'],2),
            'status'=>'draft','notes'=>$d['notes']??null,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Budget saved as draft. A different finance user must approve it.');
    }

    public function decideBudget(Request $request,int $budgetId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['decision'=>'required|in:approved,rejected','approval_note'=>'nullable|string|max:500']);
        DB::transaction(function()use($budgetId,$ids,$d,$request){
            $budget=DB::table('tagore_finance_budgets')->where('id',$budgetId)->lockForUpdate()->first();
            abort_unless($budget && in_array((int)$budget->institution_id,$ids,true),404);
            abort_unless($budget->status==='draft',422,'Only draft budgets can be reviewed.');
            abort_if((int)$budget->created_by===(int)$request->user()->id,403,'A user cannot approve or reject their own budget.');
            DB::table('tagore_finance_budgets')->where('id',$budgetId)->update([
                'status'=>$d['decision'],'approved_by'=>$request->user()->id,'approved_at'=>now(),
                'approval_note'=>$d['approval_note']??null,'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Budget '.$d['decision'].' by an independent finance reviewer.');
    }

    public function exportTally(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        // A bare GET (for example, a navigation health check) should still return a
        // useful, bounded export instead of failing validation. Explicit filters win.
        $defaults = [
            'institution_id' => $ids[0] ?? null,
            'from' => now()->startOfYear()->toDateString(),
            'to' => today()->toDateString(),
        ];
        $d=$request->validate([
            'institution_id'=>'sometimes|nullable|integer',
            'from'=>'sometimes|nullable|date',
            'to'=>'sometimes|nullable|date',
        ]);
        $d = array_merge($defaults, array_filter($d, static fn ($value) => $value !== null && $value !== ''));
        abort_unless($d['institution_id'] !== null, 403, 'No active institution is available for export.');
        $d['from'] = Carbon::parse($d['from'])->toDateString();
        $d['to'] = Carbon::parse($d['to'])->toDateString();
        abort_if($d['from'] > $d['to'], 422, 'Export start date must be on or before its end date.');
        $institutionId=(int)$d['institution_id']; abort_unless(in_array($institutionId,$ids,true),403);
        $query=DB::table('tagore_finance_journal_lines as l')
            ->join('tagore_finance_journals as j','j.id','=','l.journal_id')
            ->join('tagore_finance_accounts as a','a.id','=','l.account_id')
            ->where('j.institution_id',$institutionId)->where('j.status','posted')
            ->whereDate('j.entry_date','>=',$d['from'])->whereDate('j.entry_date','<=',$d['to'])
            ->orderBy('j.entry_date')->orderBy('j.voucher_no')->orderBy('l.id')
            ->select(['j.entry_date','j.voucher_no','j.voucher_type','j.narration','a.code as ledger_code','a.name as ledger_name','l.line_memo','l.debit','l.credit']);
        $filename='tagore-tally-ledger-'.$institutionId.'-'.$d['from'].'-'.$d['to'].'.csv';
        return response()->streamDownload(function()use($query){
            $out=fopen('php://output','w');
            fputcsv($out,['Date','Voucher No','Voucher Type','Narration','Ledger Code','Ledger Name','Line Memo','Debit','Credit']);
            $safe=function($value){$value=(string)$value;return preg_match('/^[=+@-]/',$value)?("'".$value):$value;};
            foreach($query->cursor() as $line){
                fputcsv($out,[$line->entry_date,$safe($line->voucher_no),$safe($line->voucher_type),$safe($line->narration),
                    $safe($line->ledger_code),$safe($line->ledger_name),$safe($line->line_memo),number_format((float)$line->debit,2,'.',''),number_format((float)$line->credit,2,'.','')]);
            }
            fclose($out);
        },$filename,['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function createFinancePeriod(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $data=$request->validate(['institution_id'=>'required|integer','starts_on'=>'required|date','ends_on'=>'required|date|after_or_equal:starts_on']);
        abort_unless(in_array((int)$data['institution_id'],$ids,true),403);
        abort_if(DB::table('tagore_finance_periods')->where('institution_id',$data['institution_id'])
            ->whereDate('starts_on','<=',$data['ends_on'])->whereDate('ends_on','>=',$data['starts_on'])->exists(),422,'A finance period already exists for overlapping dates.');
        DB::table('tagore_finance_periods')->insert($data+['status'=>'open','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Finance period opened.');
    }

    public function closeFinancePeriod(Request $request,int $periodId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        DB::transaction(function() use($periodId,$ids,$request){
            $period=DB::table('tagore_finance_periods')->where('id',$periodId)->lockForUpdate()->first();
            abort_unless($period && in_array((int)$period->institution_id,$ids,true),404);
            abort_unless($period->status==='open',422,'Finance period is already closed.');
            $drafts=DB::table('tagore_finance_journals')->where('institution_id',$period->institution_id)->where('status','draft')
                ->whereDate('entry_date','>=',$period->starts_on)->whereDate('entry_date','<=',$period->ends_on)->count();
            abort_if($drafts>0,422,'Post or cancel every draft journal in this period before closing it.');
            $unmatchedBankLines=DB::table('tagore_finance_bank_statement_lines')->where('institution_id',$period->institution_id)->where('status','unmatched')
                ->whereDate('transaction_date','>=',$period->starts_on)->whereDate('transaction_date','<=',$period->ends_on)->count();
            abort_if($unmatchedBankLines>0,422,'Reconcile every imported bank statement line in this period before closing it.');
            DB::table('tagore_finance_periods')->where('id',$periodId)->update(['status'=>'closed','closed_by'=>$request->user()->id,'closed_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Finance period closed. New postings in this date range are blocked.');
    }

    public function storeFinanceAccount(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['institution_id'=>'required|integer','code'=>'required|string|max:32','name'=>'required|string|max:160','account_type'=>'required|in:asset,liability,equity,income,expense','normal_balance'=>'required|in:debit,credit','cash_flow_activity'=>'nullable|in:operating,investing,financing','parent_id'=>'nullable|integer','opening_balance'=>'required|numeric|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $d['code']=strtoupper(trim($d['code']));
        $expectedNormalBalance=in_array($d['account_type'],['asset','expense'],true)?'debit':'credit';
        abort_unless($d['normal_balance']===$expectedNormalBalance,422,'Normal balance must follow the selected account type; contra accounts are not enabled in this chart.');
        abort_if(DB::table('tagore_finance_accounts')->where('institution_id',$d['institution_id'])->where('code',$d['code'])->exists(),422,'Account code already exists in this institution.');
        if(!empty($d['parent_id'])) abort_unless(DB::table('tagore_finance_accounts')->where('id',$d['parent_id'])->where('institution_id',$d['institution_id'])->exists(),422,'Parent account is outside this institution.');
        DB::table('tagore_finance_accounts')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Ledger account created.');
    }

    public function updateCashFlowActivity(Request $request, int $accountId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles, ['OWNER', 'ACCOUNTS']);
        $data = $request->validate(['cash_flow_activity' => ['nullable', 'in:operating,investing,financing']]);
        $account = DB::table('tagore_finance_accounts')->where('id', $accountId)
            ->whereIn('institution_id', $ids)->first();
        abort_unless($account, 404);
        $previous = $account->cash_flow_activity ?? null;
        $next = $data['cash_flow_activity'] ?? null;
        if ($previous === $next) return back()->with('success', 'Cash-flow classification is unchanged.');

        DB::transaction(function () use ($request, $account, $previous, $next) {
            DB::table('tagore_finance_accounts')->where('id', $account->id)->update([
                'cash_flow_activity' => $next,
                'cash_flow_activity_updated_by' => $request->user()->id,
                'cash_flow_activity_updated_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_finance_account_classification_events')->insert([
                'institution_id' => $account->institution_id,
                'account_id' => $account->id,
                'previous_activity' => $previous,
                'new_activity' => $next,
                'changed_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Cash-flow classification updated and audit-recorded.');
    }

    public function configureAssetDepreciation(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate([
            'institution_id'=>'required|integer','asset_id'=>'required|integer','serial_no'=>'nullable|string|max:120',
            'useful_life_months'=>'required|integer|min:1|max:1200','salvage_value'=>'required|numeric|min:0',
            'depreciation_method'=>'required|in:straight_line',
            'depreciation_expense_account_id'=>'required|integer',
            'accumulated_depreciation_account_id'=>'required|integer',
        ]);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $asset=DB::table('tagore_assets')->where('id',$d['asset_id'])->where('institution_id',$d['institution_id'])->whereNull('disposed_at')->first();
        abort_unless($asset,404);
        abort_if((float)$d['salvage_value']>(float)$asset->cost,422,'Salvage value cannot exceed the recorded asset cost.');
        abort_unless(DB::table('tagore_finance_accounts')->where('id',$d['depreciation_expense_account_id'])
            ->where('institution_id',$d['institution_id'])->where('account_type','expense')
            ->where('normal_balance','debit')->where('status','active')->exists(),422,
            'Depreciation expense must map to an active debit-normal expense account in this institution.');
        abort_unless(DB::table('tagore_finance_accounts')->where('id',$d['accumulated_depreciation_account_id'])
            ->where('institution_id',$d['institution_id'])->where('account_type','asset')
            ->where('normal_balance','credit')->where('status','active')->exists(),422,
            'Accumulated depreciation must map to an active credit-normal asset account in this institution.');
        DB::table('tagore_assets')->where('id',$asset->id)->update([
            'serial_no'=>$d['serial_no']??null,'useful_life_months'=>$d['useful_life_months'],
            'salvage_value'=>$d['salvage_value'],'depreciation_method'=>$d['depreciation_method'],
            'depreciation_expense_account_id'=>$d['depreciation_expense_account_id'],
            'accumulated_depreciation_account_id'=>$d['accumulated_depreciation_account_id'],
            'updated_at'=>now(),
        ]);
        return back()->with('success','Asset depreciation policy and institution ledger mappings saved.');
    }

    public function assignAsset(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL']);
        $d=$request->validate(['institution_id'=>'required|integer','asset_id'=>'required|integer','assigned_to'=>'nullable|integer','department'=>'nullable|string|max:100']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::transaction(function()use($d,$request){
            $asset=DB::table('tagore_assets')->where('id',$d['asset_id'])->where('institution_id',$d['institution_id'])->whereNull('disposed_at')->lockForUpdate()->first();
            abort_unless($asset,404);
            if(!empty($d['assigned_to'])) abort_unless(DB::table('tagore_user_roles')->where('user_id',$d['assigned_to'])->where('institution_id',$d['institution_id'])->where('status','active')->exists(),422,'Assignee has no active role in this institution.');
            DB::table('tagore_assets')->where('id',$asset->id)->update(['assigned_to'=>$d['assigned_to']??null,'department'=>$d['department']??$asset->department,'updated_at'=>now()]);
            DB::table('tagore_asset_events')->insert([
                'institution_id'=>$d['institution_id'],'asset_id'=>$asset->id,'event_type'=>'assignment',
                'from_user_id'=>$asset->assigned_to,'to_user_id'=>$d['assigned_to']??null,
                'notes'=>'Asset assignment updated.','performed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Asset assignment recorded in its history.');
    }

    public function runAssetDepreciation(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['institution_id'=>'required|integer','through_date'=>'required|date']);
        $institutionId=(int)$d['institution_id'];
        abort_unless(in_array($institutionId,$ids,true),403);
        $through=Carbon::parse($d['through_date'])->endOfMonth();
        $sourceKey='asset-depreciation:'.$institutionId.':'.$through->format('Y-m');
        $result=DB::transaction(function()use($institutionId,$through,$request,$sourceKey){
            $existing=DB::table('tagore_finance_journals')->where('source_key',$sourceKey)->first();
            if($existing) return ['updated'=>0,'journal_id'=>(int)$existing->id,'already_posted'=>true];
            $this->assertOpenPeriod($institutionId,$through->toDateString());

            $assets=DB::table('tagore_assets')->where('institution_id',$institutionId)->whereNull('disposed_at')
                ->whereNotNull('purchase_date')->whereNotNull('useful_life_months')->where('useful_life_months','>',0)
                ->lockForUpdate()->get();
            $totals=[];
            $updated=0;
            foreach($assets as $asset){
                if((float)$asset->cost <= (float)$asset->salvage_value) continue;
                $purchaseMonth=Carbon::parse($asset->purchase_date)->startOfMonth();
                if($through->lt($purchaseMonth)) continue;
                $last=$asset->last_depreciated_on ? Carbon::parse($asset->last_depreciated_on)->startOfMonth() : $purchaseMonth->copy()->subMonth();
                $months=max(0,(((int)$through->format('Y')-(int)$last->format('Y'))*12)+((int)$through->format('n')-(int)$last->format('n')));
                if($months===0) continue;
                $monthly=((float)$asset->cost-(float)$asset->salvage_value)/(int)$asset->useful_life_months;
                $remaining=max(0,(float)$asset->cost-(float)$asset->salvage_value-(float)$asset->accumulated_depreciation);
                $amount=min($remaining,round($monthly*$months,2));
                if($amount<=0) continue;

                $expenseId=(int)($asset->depreciation_expense_account_id??0);
                $accumulatedId=(int)($asset->accumulated_depreciation_account_id??0);
                if($expenseId===0 || $accumulatedId===0){
                    throw ValidationException::withMessages(['assets'=>'Every depreciable asset must have an expense and accumulated-depreciation ledger account before a depreciation run. No asset was changed.']);
                }
                $accounts=DB::table('tagore_finance_accounts')->where('institution_id',$institutionId)
                    ->where('status','active')->whereIn('id',[$expenseId,$accumulatedId])->get()->keyBy('id');
                $expense=$accounts->get($expenseId);
                $accumulated=$accounts->get($accumulatedId);
                if(!$expense || $expense->account_type!=='expense' || $expense->normal_balance!=='debit'
                    || !$accumulated || $accumulated->account_type!=='asset' || $accumulated->normal_balance!=='credit'){
                    throw ValidationException::withMessages(['assets'=>'A depreciation ledger mapping is inactive, incorrectly typed, or outside this institution. No asset was changed.']);
                }

                DB::table('tagore_assets')->where('id',$asset->id)->update([
                    'accumulated_depreciation'=>round((float)$asset->accumulated_depreciation+$amount,2),
                    'last_depreciated_on'=>$through->toDateString(),'updated_at'=>now(),
                ]);
                DB::table('tagore_asset_events')->insert([
                    'institution_id'=>$asset->institution_id,'asset_id'=>$asset->id,'event_type'=>'depreciation',
                    'amount'=>$amount,'notes'=>'Straight-line depreciation through '.$through->toDateString(),
                    'performed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
                ]);
                $key=$expenseId.':'.$accumulatedId;
                $totals[$key]=($totals[$key]??0)+$amount;
                $updated++;
            }

            if($updated===0) return ['updated'=>0,'journal_id'=>null,'already_posted'=>false];

            $voucher='ADJ-'.$institutionId.'-'.$through->format('Ym').'-'.Str::upper(Str::random(5));
            $journalId=DB::table('tagore_finance_journals')->insertGetId([
                'institution_id'=>$institutionId,'voucher_no'=>$voucher,'voucher_type'=>'adjustment',
                'entry_date'=>$through->toDateString(),'narration'=>'Asset depreciation through '.$through->toDateString(),
                'status'=>'posted','source_key'=>$sourceKey,'created_by'=>$request->user()->id,
                'posted_by'=>$request->user()->id,'posted_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($totals as $key=>$amount){
                [$expenseId,$accumulatedId]=array_map('intval',explode(':',$key));
                $amount=round($amount,2);
                DB::table('tagore_finance_journal_lines')->insert([
                    'journal_id'=>$journalId,'account_id'=>$expenseId,'line_memo'=>'Depreciation expense',
                    'debit'=>$amount,'credit'=>0,'created_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('tagore_finance_journal_lines')->insert([
                    'journal_id'=>$journalId,'account_id'=>$accumulatedId,'line_memo'=>'Accumulated depreciation',
                    'debit'=>0,'credit'=>$amount,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            return ['updated'=>$updated,'journal_id'=>$journalId,'already_posted'=>false];
        },3);

        if($result['already_posted']) return back()->with('success','Depreciation for this institution and month was already posted in journal #'.$result['journal_id'].'. No duplicate entries were created.');
        if(!$result['journal_id']) return back()->with('success','No new depreciation was due for the selected month.');
        return back()->with('success',"Depreciation posted for {$result['updated']} asset(s) to finance journal #{$result['journal_id']}.");
    }

    public function assessLibraryFine(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','LIBRARIAN']);
        $d=$request->validate(['institution_id'=>'required|integer','lending_id'=>'required|integer','amount'=>'required|numeric|min:0.01']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $loan=DB::table('books_lending as l')->join('books as b',function($join){
                $join->on('b.id','=','l.book_id')->orOn(function($legacy){$legacy->on('b.book_code','=','l.book_code_no')->whereNull('l.book_id');});
            })
            ->join('users as borrower','borrower.id','=','l.user_id')
            ->whereColumn('b.school_id','borrower.school_id')
            ->where('l.id',$d['lending_id'])->where('l.status','returned')->whereNull('l.deleted_at')->where('b.school_id',DB::table('tagore_institutions')->where('id',$d['institution_id'])->value('school_id'))
            ->first(['l.id','l.user_id']);
        abort_unless($loan && $loan->user_id,404);
        abort_if(DB::table('tagore_library_fines')->where('lending_id',$loan->id)->exists(),422,'A fine has already been assessed for this lending record.');
        DB::table('tagore_library_fines')->insert([
            'institution_id'=>$d['institution_id'],'lending_id'=>$loan->id,'user_id'=>$loan->user_id,
            'amount'=>round((float)$d['amount'],2),'paid_amount'=>0,'status'=>'unpaid','assessed_on'=>today(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Library fine assessed. It is separately recorded from the original loan.');
    }

    public function payLibraryFine(Request $request,int $fineId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS','CASHIER']);
        $d=$request->validate(['amount'=>'required|numeric|min:0.01']);
        DB::transaction(function()use($fineId,$ids,$d){
            $fine=DB::table('tagore_library_fines')->where('id',$fineId)->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($fine,404);
            $next=round((float)$fine->paid_amount+(float)$d['amount'],2);
            abort_if($next>(float)$fine->amount+0.001,422,'Payment exceeds the outstanding fine balance.');
            DB::table('tagore_library_fines')->where('id',$fineId)->update([
                'paid_amount'=>$next,'status'=>$next+0.001>=(float)$fine->amount?'paid':'partial',
                'paid_at'=>$next+0.001>=(float)$fine->amount?now():null,'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Library fine payment recorded.');
    }

    public function storeAssetMaintenance(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS']);
        $d=$request->validate(['institution_id'=>'required|integer','asset_id'=>'required|integer','description'=>'required|string|max:500','cost'=>'required|numeric|min:0','service_date'=>'required|date']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_unless(DB::table('tagore_assets')->where('id',$d['asset_id'])->where('institution_id',$d['institution_id'])->whereNull('disposed_at')->exists(),422,'Asset is outside the institution or already disposed.');
        DB::table('tagore_asset_maintenance')->insert($d+['status'=>'open','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Asset maintenance record created.');
    }

    public function decideAssetMaintenance(Request $request,int $maintenanceId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['decision'=>'required|in:approved,rejected']);
        DB::transaction(function()use($maintenanceId,$ids,$request,$d){
            $item=DB::table('tagore_asset_maintenance')->where('id',$maintenanceId)->lockForUpdate()->first();
            abort_unless($item && in_array((int)$item->institution_id,$ids,true),404);
            abort_unless($item->status==='open',422,'Maintenance request has already been decided.');
            abort_if($d['decision']==='approved' && (int)$item->created_by===(int)$request->user()->id,403,'A maintenance requester cannot approve their own expense.');
            DB::table('tagore_asset_maintenance')->where('id',$maintenanceId)->update([
                'status'=>$d['decision'],'approved_by'=>$request->user()->id,'approved_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Asset maintenance decision recorded.');
    }

    public function requestAssetDisposal(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL']);
        $d=$request->validate(['institution_id'=>'required|integer','asset_id'=>'required|integer','reason'=>'required|string|max:2000','sale_amount'=>'required|numeric|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_unless(DB::table('tagore_assets')->where('id',$d['asset_id'])->where('institution_id',$d['institution_id'])->whereNull('disposed_at')->exists(),422);
        abort_if(DB::table('tagore_asset_disposals')->where('asset_id',$d['asset_id'])->where('status','pending')->exists(),422,'A disposal request is already pending for this asset.');
        DB::table('tagore_asset_disposals')->insert($d+['status'=>'pending','requested_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Asset disposal submitted for independent Owner/Accounts approval.');
    }

    public function decideAssetDisposal(Request $request,int $disposalId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','ACCOUNTS']);
        $d=$request->validate(['decision'=>'required|in:approved,rejected']);
        DB::transaction(function() use($disposalId,$ids,$request,$d){
            $item=DB::table('tagore_asset_disposals')->where('id',$disposalId)->lockForUpdate()->first();
            abort_unless($item && in_array((int)$item->institution_id,$ids,true),404);
            abort_unless($item->status==='pending',422,'This disposal request has already been decided.');
            abort_if($d['decision']==='approved' && (int)$item->requested_by===(int)$request->user()->id,403,'A disposal requester cannot approve their own disposal.');
            DB::table('tagore_asset_disposals')->where('id',$disposalId)->update(['status'=>$d['decision'],'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()]);
            if($d['decision']==='approved'){
                DB::table('tagore_assets')->where('id',$item->asset_id)->where('institution_id',$item->institution_id)->update(['status'=>'disposed','disposed_at'=>now(),'updated_at'=>now()]);
                DB::table('tagore_asset_events')->insert(['institution_id'=>$item->institution_id,'asset_id'=>$item->asset_id,'event_type'=>'disposed','amount'=>$item->sale_amount,'notes'=>$item->reason,'performed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return back()->with('success','Asset disposal decision recorded.');
    }

    public function storeMessPurchaseOrder(Request $request)
    {
        [$roles,$ids]=$this->scope($request);
        $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','MESS_INCHARGE']);
        $d=$request->validate([
            'institution_id'=>'required|integer','vendor_id'=>'required|integer',
            'items_json'=>'required|json','notes'=>'nullable|string|max:2000',
        ]);
        $institutionId=(int)$d['institution_id'];
        abort_unless(in_array($institutionId,$ids,true),403);
        abort_unless(DB::table('tagore_inventory_vendors')->where('id',$d['vendor_id'])
            ->where('institution_id',$institutionId)->where('status','active')->exists(),422,
            'Mess vendor must be active in the selected institution.');
        $items=json_decode($d['items_json'],true);
        $items=Validator::make(['items'=>$items],[
            'items'=>['required','array','min:1','max:100'],
            'items.*.stock_item_id'=>['required','integer','distinct'],
            'items.*.quantity'=>['required','numeric','gt:0'],
            'items.*.unit_cost'=>['required','numeric','min:0'],
        ])->validate()['items'];
        $total=0.0;
        foreach($items as $line){
            abort_unless(DB::table('tagore_hostel_mess_stock_items')->where('id',$line['stock_item_id'])
                ->where('institution_id',$institutionId)->where('status','active')->exists(),422,
                'Every mess purchase item must be active in the selected institution.');
            $total+=((float)$line['quantity']*(float)$line['unit_cost']);
        }
        $poId=DB::transaction(function()use($d,$items,$institutionId,$total,$request){
            $id=DB::table('tagore_hostel_mess_purchase_orders')->insertGetId([
                'institution_id'=>$institutionId,'vendor_id'=>$d['vendor_id'],
                'po_no'=>'MPO-'.$institutionId.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'order_date'=>today()->toDateString(),'total_amount'=>round($total,2),'status'=>'draft',
                'created_by'=>$request->user()->id,'notes'=>$d['notes']??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($items as $line){
                $quantity=round((float)$line['quantity'],3);
                $unitCost=round((float)$line['unit_cost'],2);
                DB::table('tagore_hostel_mess_purchase_order_lines')->insert([
                    'purchase_order_id'=>$id,'stock_item_id'=>$line['stock_item_id'],
                    'ordered_quantity'=>$quantity,'received_quantity'=>0,'unit_cost'=>$unitCost,
                    'line_total'=>round($quantity*$unitCost,2),'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            return $id;
        },3);
        return back()->with('success','Mess purchase order #'.$poId.' saved as draft for independent approval.');
    }

    public function approveMessPurchaseOrder(Request $request,int $id)
    {
        [$roles,$ids]=$this->scope($request);
        $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS']);
        DB::transaction(function()use($id,$ids,$request){
            $po=DB::table('tagore_hostel_mess_purchase_orders')->where('id',$id)
                ->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($po,404);
            abort_unless($po->status==='draft',422,'Only draft mess purchase orders can be approved.');
            abort_if((int)$po->created_by===(int)$request->user()->id,403,'A purchase order creator cannot approve their own order.');
            DB::table('tagore_hostel_mess_purchase_orders')->where('id',$id)->update([
                'status'=>'approved','approved_by'=>$request->user()->id,'approved_at'=>now(),'updated_at'=>now(),
            ]);
        },3);
        return back()->with('success','Mess purchase order approved. Goods can now be received against the approved quantities.');
    }

    public function receiveMessPurchaseOrder(Request $request,int $id)
    {
        [$roles,$ids]=$this->scope($request);
        $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','MESS_INCHARGE']);
        $po=DB::table('tagore_hostel_mess_purchase_orders')->where('id',$id)->whereIn('institution_id',$ids)->first();
        abort_unless($po,404);
        $d=$request->validate([
            'client_reference'=>'required|string|max:100','lines_json'=>'required|json',
            'notes'=>'nullable|string|max:2000',
        ]);
        $lines=json_decode($d['lines_json'],true);
        $lines=Validator::make(['lines'=>$lines],[
            'lines'=>['required','array','min:1','max:100'],
            'lines.*.purchase_order_item_id'=>['required','integer','distinct'],
            'lines.*.received_quantity'=>['required','numeric','gt:0'],
            'lines.*.unit_cost'=>['nullable','numeric','min:0'],
        ])->validate()['lines'];
        $reference=trim($d['client_reference']);
        $grnId=DB::transaction(function()use($id,$po,$ids,$d,$lines,$reference,$request){
            $existing=DB::table('tagore_hostel_mess_goods_receipts')
                ->where('institution_id',$po->institution_id)->where('client_reference',$reference)->first();
            if($existing){
                abort_unless((int)$existing->purchase_order_id===$id,422,'This supplier reference is already used for another mess purchase order.');
                return (int)$existing->id;
            }
            $lockedPo=DB::table('tagore_hostel_mess_purchase_orders')->where('id',$id)
                ->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($lockedPo && in_array($lockedPo->status,['approved','partial'],true),422,
                'Only approved or partially received mess purchase orders can be received.');
            $grnNo='MGRN-'.$po->institution_id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
            $receiptId=DB::table('tagore_hostel_mess_goods_receipts')->insertGetId([
                'institution_id'=>$po->institution_id,'purchase_order_id'=>$id,'grn_no'=>$grnNo,
                'client_reference'=>$reference,'received_by'=>$request->user()->id,'received_at'=>now(),
                'total_amount'=>0,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $receiptTotal=0.0;
            foreach($lines as $input){
                $poLine=DB::table('tagore_hostel_mess_purchase_order_lines')->where('id',(int)$input['purchase_order_item_id'])
                    ->where('purchase_order_id',$id)->lockForUpdate()->first();
                abort_unless($poLine,422,'A selected line does not belong to this mess purchase order.');
                $received=round((float)$input['received_quantity'],3);
                $remaining=round((float)$poLine->ordered_quantity-(float)$poLine->received_quantity,3);
                abort_if($received<=0 || $received>$remaining,422,'Received quantity must be positive and cannot exceed the outstanding order quantity.');
                $unitCost=round((float)($input['unit_cost']??$poLine->unit_cost),2);
                $item=DB::table('tagore_hostel_mess_stock_items')->where('id',$poLine->stock_item_id)
                    ->where('institution_id',$po->institution_id)->where('status','active')->lockForUpdate()->first();
                abort_unless($item,422,'A mess stock item is missing or inactive in the selected institution.');
                $oldQuantity=(float)$item->quantity;
                $newQuantity=round($oldQuantity+$received,3);
                $newValue=($oldQuantity*(float)$item->unit_cost)+($received*$unitCost);
                $weightedCost=$newQuantity>0?round($newValue/$newQuantity,2):$unitCost;
                $lineTotal=round($received*$unitCost,2);
                $receiptTotal+=$lineTotal;
                DB::table('tagore_hostel_mess_stock_items')->where('id',$item->id)->update([
                    'quantity'=>$newQuantity,'unit_cost'=>$weightedCost,'updated_at'=>now(),
                ]);
                DB::table('tagore_hostel_mess_stock_movements')->insert([
                    'institution_id'=>$po->institution_id,'stock_item_id'=>$item->id,'movement_type'=>'received',
                    'quantity'=>$received,'unit_cost'=>$unitCost,'reference'=>$grnNo,
                    'notes'=>'Mess PO '.$lockedPo->po_no.' · supplier reference '.$reference,
                    'performed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('tagore_hostel_mess_goods_receipt_lines')->insert([
                    'goods_receipt_id'=>$receiptId,'purchase_order_item_id'=>$poLine->id,'stock_item_id'=>$item->id,
                    'received_quantity'=>$received,'unit_cost'=>$unitCost,'line_total'=>$lineTotal,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('tagore_hostel_mess_purchase_order_lines')->where('id',$poLine->id)->update([
                    'received_quantity'=>round((float)$poLine->received_quantity+$received,3),'updated_at'=>now(),
                ]);
            }
            $outstanding=DB::table('tagore_hostel_mess_purchase_order_lines')->where('purchase_order_id',$id)
                ->whereRaw('received_quantity < ordered_quantity')->exists();
            DB::table('tagore_hostel_mess_purchase_orders')->where('id',$id)->update([
                'status'=>$outstanding?'partial':'received','updated_at'=>now(),
            ]);
            DB::table('tagore_hostel_mess_goods_receipts')->where('id',$receiptId)->update([
                'total_amount'=>round($receiptTotal,2),'updated_at'=>now(),
            ]);
            $journalId=$this->postMessGoodsReceiptFinanceJournal((int)$po->institution_id,(int)$receiptId,round($receiptTotal,2),(int)$request->user()->id);
            DB::table('tagore_hostel_mess_goods_receipts')->where('id',$receiptId)->update([
                'finance_journal_id'=>$journalId,'updated_at'=>now(),
            ]);
            return $receiptId;
        },3);
        return back()->with('success','Mess goods receipt #'.$grnId.' recorded. Stock and weighted-average valuation updated.');
    }

    public function moveMessStock(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','MESS_INCHARGE']);
        $d=$request->validate(['institution_id'=>'required|integer','stock_item_id'=>'required|integer','movement_type'=>'required|in:received,consumed,wastage,adjustment','quantity'=>'required|numeric|min:0.001','unit_cost'=>'nullable|numeric|min:0','reference'=>'nullable|string|max:120','notes'=>'nullable|string|max:2000']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::transaction(function() use($d,$request){
            $item=DB::table('tagore_hostel_mess_stock_items')->where('id',$d['stock_item_id'])->where('institution_id',$d['institution_id'])->lockForUpdate()->first();
            abort_unless($item && $item->status==='active',404);
            $qty=(float)$d['quantity']; $type=$d['movement_type'];
            $oldQuantity=(float)$item->quantity; $oldCost=(float)$item->unit_cost;
            $movementUnitCost=$type==='received'?(float)($d['unit_cost']??$oldCost):$oldCost;
            $next=$oldQuantity + ($type==='received' ? $qty : ($type==='adjustment' ? $qty : -$qty));
            abort_if($next<0,422,'Mess stock cannot become negative.');
            $nextCost=$type==='received' && $next>0 ? round((($oldQuantity*$oldCost)+($qty*$movementUnitCost))/$next,2) : $oldCost;
            DB::table('tagore_hostel_mess_stock_items')->where('id',$item->id)->update(['quantity'=>$next,'unit_cost'=>$nextCost,'updated_at'=>now()]);
            $movementId=DB::table('tagore_hostel_mess_stock_movements')->insertGetId([
                'institution_id'=>$d['institution_id'],'stock_item_id'=>$item->id,'movement_type'=>$type,'quantity'=>$qty,
                'value_direction'=>$next>$oldQuantity?'increase':'decrease',
                'unit_cost'=>$movementUnitCost,'reference'=>$d['reference']??null,'notes'=>$d['notes']??null,
                'performed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $movement=DB::table('tagore_hostel_mess_stock_movements')->where('id',$movementId)->first();
            $journalId=$this->postMessStockMovementFinanceJournal($movement,(int)$request->user()->id);
            if($journalId) DB::table('tagore_hostel_mess_stock_movements')->where('id',$movementId)->update(['finance_journal_id'=>$journalId,'updated_at'=>now()]);
        });
        return back()->with('success','Mess stock movement recorded with an append-only movement entry.');
    }

    public function storeMessStockItem(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','MESS_INCHARGE']);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:160','unit'=>'required|string|max:24','reorder_level'=>'required|numeric|min:0','unit_cost'=>'required|numeric|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_if(DB::table('tagore_hostel_mess_stock_items')->where('institution_id',$d['institution_id'])->whereRaw('LOWER(name)=?', [mb_strtolower(trim($d['name']))])->exists(),422,'A stock item with this name already exists in the institution.');
        DB::table('tagore_hostel_mess_stock_items')->insert($d+['quantity'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Mess stock item added.');
    }

    public function storeTimetableSlot(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['institution_id'=>'required|integer','academic_year_id'=>'required|integer','standard_link_id'=>'required|integer','teacher_id'=>'required|integer','subject_id'=>'nullable|integer','room'=>'nullable|string|max:80','day_of_week'=>'required|integer|between:1,7','period_no'=>'required|integer|min:1|max:16','starts_at'=>'required|date_format:H:i','ends_at'=>'required|date_format:H:i|after:starts_at']);
        $institution=DB::table('tagore_institutions')->where('id',$d['institution_id'])->whereIn('id',$ids)->first(['id','school_id']);
        abort_unless($institution,404);
        abort_unless(DB::table('academic_years')->where('id',$d['academic_year_id'])->where('school_id',$institution->school_id)->where('status',1)->whereNull('deleted_at')->exists(),422,'Academic year is not active for the selected institution.');
        abort_unless(DB::table('standards_link')->where('id',$d['standard_link_id'])->where('school_id',$institution->school_id)->where('status',1)->whereNull('deleted_at')->exists(),422,'Class does not belong to the selected institution or is inactive.');
        abort_unless($this->hasRole((int)$d['teacher_id'],'TEACHER',(int)$d['institution_id']),422,'Teacher must have an active Teacher assignment in this institution.');
        $conflict=DB::table('tagore_timetable_slots')->where('institution_id',$d['institution_id'])->where('academic_year_id',$d['academic_year_id'])->where('status','active')->where('day_of_week',$d['day_of_week'])
            ->where(function($q)use($d){$q->where('starts_at','<',$d['ends_at'])->where('ends_at','>',$d['starts_at']);})
            ->where(function($q)use($d){$q->where('teacher_id',$d['teacher_id'])->orWhere(function($r)use($d){if(!empty($d['room']))$r->where('room',$d['room']);else $r->whereRaw('1=0');});})
            ->exists();
        abort_if($conflict,422,'Teacher or room is already booked during this time.');
        abort_if(DB::table('tagore_timetable_slots')->where('institution_id',$d['institution_id'])->where('academic_year_id',$d['academic_year_id'])->where('standard_link_id',$d['standard_link_id'])->where('day_of_week',$d['day_of_week'])->where('status','active')->where('starts_at','<',$d['ends_at'])->where('ends_at','>',$d['starts_at'])->exists(),422,'This class already has an overlapping timetable slot.');
        abort_if(DB::table('tagore_timetable_slots')->where('institution_id',$d['institution_id'])->where('academic_year_id',$d['academic_year_id'])->where('standard_link_id',$d['standard_link_id'])->where('day_of_week',$d['day_of_week'])->where('period_no',$d['period_no'])->where('status','active')->exists(),422,'This class period already has a timetable entry.');
        DB::table('tagore_timetable_slots')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Timetable slot saved after teacher, room and class-period conflict checks.');
    }

    public function suggestSubstitutions(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        $this->allow($roles, ['OWNER', 'PRINCIPAL', 'COORDINATOR']);
        $data = $request->validate([
            'slot_id' => ['required', 'integer'],
            'substitution_date' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $slot = DB::table('tagore_timetable_slots')->where('id', $data['slot_id'])
            ->whereIn('institution_id', $ids)->where('status', 'active')->first();
        abort_unless($slot, 404);
        abort_unless((int) $slot->day_of_week === (int) Carbon::parse($data['substitution_date'])->dayOfWeekIso, 422,
            'The selected date does not match this timetable slot day.');
        abort_if(DB::table('tagore_timetable_substitutions')->where('slot_id', $slot->id)
            ->where('substitution_date', $data['substitution_date'])->whereIn('status', ['pending', 'approved'])->exists(),
            409, 'A pending or approved substitute is already recorded for this slot and date.');

        $institution = DB::table('tagore_institutions')->where('id', $slot->institution_id)->first(['school_id']);
        abort_unless($institution, 404);

        $candidates = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as role', 'role.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->where('ur.institution_id', $slot->institution_id)
            ->where('ur.status', 'active')->where('role.code', 'TEACHER')->where('role.status', 'active')
            ->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where('u.id', '!=', $slot->teacher_id)
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $data['substitution_date']))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $data['substitution_date']))
            ->whereNotExists(function ($query) use ($slot) {
                $query->selectRaw('1')->from('tagore_timetable_slots as busy')
                    ->whereColumn('busy.teacher_id', 'u.id')
                    ->where('busy.institution_id', $slot->institution_id)
                    ->where('busy.academic_year_id', $slot->academic_year_id)
                    ->where('busy.day_of_week', $slot->day_of_week)
                    ->where('busy.status', 'active')
                    ->where('busy.starts_at', '<', $slot->ends_at)
                    ->where('busy.ends_at', '>', $slot->starts_at);
            })
            ->whereNotExists(function ($query) use ($slot, $data) {
                $query->selectRaw('1')->from('tagore_timetable_substitutions as busy_sub')
                    ->join('tagore_timetable_slots as busy_slot', 'busy_slot.id', '=', 'busy_sub.slot_id')
                    ->whereColumn('busy_sub.substitute_teacher_id', 'u.id')
                    ->where('busy_sub.institution_id', $slot->institution_id)
                    ->where('busy_sub.substitution_date', $data['substitution_date'])
                    ->whereIn('busy_sub.status', ['pending', 'approved'])
                    ->where('busy_slot.starts_at', '<', $slot->ends_at)
                    ->where('busy_slot.ends_at', '>', $slot->starts_at);
            })
            ->whereNotExists(function ($query) use ($institution, $data) {
                $query->selectRaw('1')->from('teacher_leave_applications as leave')
                    ->whereColumn('leave.user_id', 'u.id')
                    ->where('leave.school_id', $institution->school_id)
                    ->whereNull('leave.deleted_at')->where('leave.status', 'approved')
                    ->whereDate('leave.from_date', '<=', $data['substitution_date'])
                    ->whereDate('leave.to_date', '>=', $data['substitution_date']);
            })
            ->select('u.id', 'u.name')
            ->selectSub(function ($query) use ($slot) {
                $query->from('tagore_timetable_slots as workload')->selectRaw('COUNT(*)')
                    ->whereColumn('workload.teacher_id', 'u.id')
                    ->where('workload.institution_id', $slot->institution_id)
                    ->where('workload.academic_year_id', $slot->academic_year_id)
                    ->where('workload.status', 'active');
            }, 'weekly_load')
            ->selectSub(function ($query) use ($slot) {
                $query->from('tagore_timetable_slots as subject_load')->selectRaw('COUNT(*)')
                    ->whereColumn('subject_load.teacher_id', 'u.id')
                    ->where('subject_load.institution_id', $slot->institution_id)
                    ->where('subject_load.academic_year_id', $slot->academic_year_id)
                    ->where('subject_load.subject_id', $slot->subject_id)
                    ->where('subject_load.status', 'active');
            }, 'subject_matches')
            ->distinct()->orderByDesc('subject_matches')->orderBy('weekly_load')->orderBy('u.name')
            ->limit(100)->get();

        return response()->json([
            'slot' => ['id' => (int) $slot->id, 'starts_at' => $slot->starts_at, 'ends_at' => $slot->ends_at],
            'suggestions' => $candidates->map(fn ($teacher) => [
                'id' => (int) $teacher->id,
                'name' => $teacher->name,
                'weekly_load' => (int) $teacher->weekly_load,
                'subject_matches' => (int) $teacher->subject_matches,
                'reason' => (int) $teacher->subject_matches > 0 ? 'Subject experience' : 'Free period',
            ])->values(),
        ]);
    }

    public function requestSubstitution(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['slot_id'=>'required|integer','substitute_teacher_id'=>'required|integer','substitution_date'=>'required|date|after_or_equal:today','reason'=>'required|string|max:500']);
        $slot=DB::table('tagore_timetable_slots')->where('id',$d['slot_id'])->whereIn('institution_id',$ids)->where('status','active')->first();
        abort_unless($slot,404);
        abort_unless($this->hasRole((int)$d['substitute_teacher_id'],'TEACHER',(int)$slot->institution_id),422,'Substitute must be an active teacher in the same institution.');
        abort_if((int)$slot->teacher_id===(int)$d['substitute_teacher_id'],422,'Substitute teacher must differ from the original teacher.');
        abort_unless((int)$slot->day_of_week === (int) Carbon::parse($d['substitution_date'])->dayOfWeekIso,422,'The selected date does not match this timetable slot day.');
        abort_if(DB::table('tagore_timetable_substitutions')->where('slot_id',$slot->id)->where('substitution_date',$d['substitution_date'])->whereIn('status',['pending','approved'])->exists(),409,'A pending or approved substitute is already recorded for this slot and date.');
        $schoolId=(int)DB::table('tagore_institutions')->where('id',$slot->institution_id)->value('school_id');
        abort_if(DB::table('teacher_leave_applications')->where('user_id',$d['substitute_teacher_id'])->where('school_id',$schoolId)->whereNull('deleted_at')->where('status','approved')->whereDate('from_date','<=',$d['substitution_date'])->whereDate('to_date','>=',$d['substitution_date'])->exists(),422,'Substitute teacher is on approved leave for this date.');
        $regularConflict=DB::table('tagore_timetable_slots')->where('institution_id',$slot->institution_id)->where('academic_year_id',$slot->academic_year_id)
            ->where('teacher_id',$d['substitute_teacher_id'])->where('day_of_week',$slot->day_of_week)->where('status','active')
            ->where('starts_at','<',$slot->ends_at)->where('ends_at','>',$slot->starts_at)->exists();
        abort_if($regularConflict,422,'Substitute teacher already has a regular class during this period.');
        $conflict=DB::table('tagore_timetable_substitutions as s')->join('tagore_timetable_slots as t','t.id','=','s.slot_id')
            ->where('s.institution_id',$slot->institution_id)->where('s.substitution_date',$d['substitution_date'])
            ->where('s.substitute_teacher_id',$d['substitute_teacher_id'])->whereIn('s.status',['pending','approved'])
            ->where('t.starts_at','<',$slot->ends_at)->where('t.ends_at','>',$slot->starts_at)->exists();
        abort_if($conflict,422,'Substitute teacher already has an approved overlapping class on this date.');
        DB::table('tagore_timetable_substitutions')->insert([
            'institution_id'=>$slot->institution_id,'slot_id'=>$slot->id,'original_teacher_id'=>$slot->teacher_id,
            'substitute_teacher_id'=>$d['substitute_teacher_id'],'substitution_date'=>$d['substitution_date'],'reason'=>$d['reason'],
            'status'=>'pending','requested_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Substitution request submitted for Principal/Owner approval.');
    }

    public function decideSubstitution(Request $request,int $substitutionId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL']);
        $d=$request->validate(['decision'=>'required|in:approved,rejected']);
        DB::transaction(function()use($substitutionId,$ids,$request,$d){
            $s=DB::table('tagore_timetable_substitutions')->where('id',$substitutionId)->lockForUpdate()->first();
            abort_unless($s && in_array((int)$s->institution_id,$ids,true),404);
            abort_unless($s->status==='pending',422,'Substitution has already been decided.');
            if($d['decision']==='approved'){
                $slot=DB::table('tagore_timetable_slots')->where('id',$s->slot_id)->first();
                abort_unless($slot && (int)$slot->day_of_week === (int) Carbon::parse($s->substitution_date)->dayOfWeekIso,422,'Substitution date no longer matches the timetable slot.');
                $regularConflict=DB::table('tagore_timetable_slots')->where('institution_id',$slot->institution_id)->where('academic_year_id',$slot->academic_year_id)
                    ->where('teacher_id',$s->substitute_teacher_id)->where('day_of_week',$slot->day_of_week)->where('status','active')
                    ->where('starts_at','<',$slot->ends_at)->where('ends_at','>',$slot->starts_at)->exists();
                abort_if($regularConflict,422,'Substitute teacher has a regular timetable conflict.');
                $schoolId=(int)DB::table('tagore_institutions')->where('id',$s->institution_id)->value('school_id');
                abort_if(DB::table('teacher_leave_applications')->where('user_id',$s->substitute_teacher_id)->where('school_id',$schoolId)->whereNull('deleted_at')->where('status','approved')->whereDate('from_date','<=',$s->substitution_date)->whereDate('to_date','>=',$s->substitution_date)->exists(),422,'Substitute teacher is on approved leave for this date.');
                abort_if(DB::table('tagore_timetable_substitutions')->where('slot_id',$s->slot_id)->where('substitution_date',$s->substitution_date)->where('status','approved')->where('id','!=',$s->id)->exists(),409,'Another substitute is already approved for this slot and date.');
                $conflict=DB::table('tagore_timetable_substitutions as other')->join('tagore_timetable_slots as t','t.id','=','other.slot_id')
                    ->where('other.institution_id',$s->institution_id)->where('other.substitution_date',$s->substitution_date)
                    ->where('other.substitute_teacher_id',$s->substitute_teacher_id)->whereIn('other.status',['pending','approved'])->where('other.id','!=',$s->id)
                    ->where('t.starts_at','<',$slot->ends_at)->where('t.ends_at','>',$slot->starts_at)->exists();
                abort_if($conflict,422,'Substitute teacher has an overlapping approved class.');
            }
            DB::table('tagore_timetable_substitutions')->where('id',$substitutionId)->update(['status'=>$d['decision'],'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Substitution decision recorded.');
    }

    public function reserveBook(Request $request)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','PRINCIPAL','COORDINATOR','TEACHER','LIBRARIAN','STUDENT','PARENT']);
        $d=$request->validate(['institution_id'=>'required|integer','book_id'=>'required|integer','user_id'=>'nullable|integer','reserved_until'=>'nullable|date|after_or_equal:today']);
        $institution=DB::table('tagore_institutions')->where('id',$d['institution_id'])->whereIn('id',$ids)->first(['id','school_id']);
        abort_unless($institution,404);
        $book=DB::table('books')->where('id',$d['book_id'])->where('school_id',$institution->school_id)->first(['id','availability']);
        abort_unless($book,422,'Book does not belong to the selected institution.');
        $borrowerId=(int)($d['user_id']??$request->user()->id);
        if($roles->intersect(['PARENT','STUDENT'])->isNotEmpty()) abort_unless($borrowerId===(int)$request->user()->id,403,'Students and parents may reserve only for their own signed-in account.');
        abort_unless(DB::table('users')->where('id',$borrowerId)->where('school_id',$institution->school_id)->whereNull('deleted_at')->exists(),422,'Borrower must belong to the selected school.');
        abort_if(DB::table('tagore_library_reservations')->where('institution_id',$institution->id)->where('book_id',$book->id)->where('user_id',$borrowerId)->whereIn('status',['queued','ready'])->exists(),422,'This borrower already has an active reservation for the book.');
        DB::table('tagore_library_reservations')->insert([
            'institution_id'=>$institution->id,'book_id'=>$book->id,'user_id'=>$borrowerId,'reserved_until'=>$d['reserved_until']??null,
            'status'=>'queued','created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Book reservation queued.');
    }

    private function postMessStockMovementFinanceJournal(object $movement, int $userId): ?int
    {
        $amount=round((float)$movement->quantity*(float)$movement->unit_cost,2);
        if($amount<=0) return null;
        $sourceKey='hostel-mess-movement:'.$movement->id;
        $existing=DB::table('tagore_finance_journals')->where('source_key',$sourceKey)->value('id');
        if($existing) return (int)$existing;
        $mapping=DB::table('tagore_inventory_finance_mappings')->where('institution_id',$movement->institution_id)->first();
        abort_unless($mapping,422,'Configure hostel mess inventory finance accounts before posting a valued stock movement.');
        $accountIds=[(int)$mapping->inventory_asset_account_id];
        if($movement->movement_type==='received') {
            abort_unless($mapping->inventory_payable_account_id,422,'Configure the supplier payable account before recording received mess stock.');
            $accountIds[]=(int)$mapping->inventory_payable_account_id;
        } else {
            $accountIds[]=(int)$mapping->inventory_adjustment_account_id;
        }
        $accounts=DB::table('tagore_finance_accounts')->where('institution_id',$movement->institution_id)
            ->where('status','active')->whereIn('id',$accountIds)->get()->keyBy('id');
        $asset=$accounts->get((int)$mapping->inventory_asset_account_id);
        $counter=$movement->movement_type==='received'
            ? $accounts->get((int)$mapping->inventory_payable_account_id)
            : $accounts->get((int)$mapping->inventory_adjustment_account_id);
        abort_unless($asset && $asset->account_type==='asset' && $asset->normal_balance==='debit',422,'Mess inventory asset mapping is invalid.');
        if($movement->movement_type==='received') {
            abort_unless($counter && $counter->account_type==='liability' && $counter->normal_balance==='credit',422,'Mess supplier payable mapping is invalid.');
        } else {
            abort_unless($counter && $counter->account_type==='expense' && $counter->normal_balance==='debit',422,'Mess consumption / adjustment expense mapping is invalid.');
        }
        $entryDate=today()->toDateString();
        $this->assertOpenPeriod((int)$movement->institution_id,$entryDate);
        $increase=$movement->value_direction==='increase';
        $debitAccountId=$increase?(int)$asset->id:(int)$counter->id;
        $creditAccountId=$increase?(int)$counter->id:(int)$asset->id;
        $journalId=DB::table('tagore_finance_journals')->insertGetId([
            'institution_id'=>$movement->institution_id,
            'voucher_no'=>'MMV-'.$movement->institution_id.'-'.$movement->id,
            'voucher_type'=>$movement->movement_type==='received'?'purchase':'adjustment',
            'entry_date'=>$entryDate,
            'narration'=>'Hostel mess stock movement #'.$movement->id.' ('.$movement->movement_type.')',
            'status'=>'posted','source_key'=>$sourceKey,'created_by'=>$userId,'posted_by'=>$userId,
            'posted_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            ['journal_id'=>$journalId,'account_id'=>$debitAccountId,'line_memo'=>'Mess stock '.$movement->movement_type,'debit'=>$amount,'credit'=>0,'created_at'=>now(),'updated_at'=>now()],
            ['journal_id'=>$journalId,'account_id'=>$creditAccountId,'line_memo'=>'Mess stock '.$movement->movement_type,'debit'=>0,'credit'=>$amount,'created_at'=>now(),'updated_at'=>now()],
        ]);
        return (int)$journalId;
    }

    private function postMessGoodsReceiptFinanceJournal(int $institutionId, int $receiptId, float $amount, int $userId): int
    {
        $sourceKey = 'hostel-mess-grn:'.$receiptId;
        $existing = DB::table('tagore_finance_journals')->where('source_key', $sourceKey)->value('id');
        if ($existing) return (int) $existing;
        abort_if($amount <= 0, 422, 'A zero-value mess goods receipt cannot create a payable journal.');

        $mapping = DB::table('tagore_inventory_finance_mappings')->where('institution_id', $institutionId)->first();
        abort_unless($mapping && $mapping->inventory_payable_account_id, 422,
            'Configure inventory asset and supplier payable accounts before receiving mess supplies.');
        $accounts = DB::table('tagore_finance_accounts')->where('institution_id', $institutionId)
            ->where('status', 'active')->whereIn('id', [
                $mapping->inventory_asset_account_id, $mapping->inventory_payable_account_id,
            ])->get()->keyBy('id');
        $asset = $accounts->get((int) $mapping->inventory_asset_account_id);
        $payable = $accounts->get((int) $mapping->inventory_payable_account_id);
        abort_unless($asset && $asset->account_type === 'asset' && $asset->normal_balance === 'debit'
            && $payable && $payable->account_type === 'liability' && $payable->normal_balance === 'credit',
            422, 'Mess procurement finance mapping is inactive or invalid.');
        $entryDate = today()->toDateString();
        $this->assertOpenPeriod($institutionId, $entryDate);

        $journalId = DB::table('tagore_finance_journals')->insertGetId([
            'institution_id' => $institutionId,
            'voucher_no' => 'MGRN-'.$institutionId.'-'.$receiptId,
            'voucher_type' => 'purchase',
            'entry_date' => $entryDate,
            'narration' => 'Hostel mess goods receipt #'.$receiptId,
            'status' => 'posted',
            'source_key' => $sourceKey,
            'created_by' => $userId,
            'posted_by' => $userId,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            ['journal_id' => $journalId, 'account_id' => $asset->id, 'line_memo' => 'Mess inventory received', 'debit' => round($amount, 2), 'credit' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['journal_id' => $journalId, 'account_id' => $payable->id, 'line_memo' => 'Mess supplier payable', 'debit' => 0, 'credit' => round($amount, 2), 'created_at' => now(), 'updated_at' => now()],
        ]);
        return (int) $journalId;
    }

    private function assertOpenPeriod(int $institutionId,string $date): void
    {
        $closed=DB::table('tagore_finance_periods')->where('institution_id',$institutionId)->where('status','closed')
            ->whereDate('starts_on','<=',$date)->whereDate('ends_on','>=',$date)->exists();
        abort_if($closed,422,'The selected accounting date belongs to a closed finance period.');
    }

    private function scope(Request $request): array
    {
        $roles=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')->where('r.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique()->values();
        if($roles->contains('OWNER') || $roles->contains('ACCOUNTS')) $ids=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($id)=>(int)$id)->all();
        else $ids=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')->where('r.status','active')->whereNotNull('ur.institution_id')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('ur.institution_id')->map(fn($id)=>(int)$id)->unique()->values()->all();
        return [$roles,$ids];
    }

    private function allow($roles,array $allowed): void
    {
        abort_unless($roles->contains('OWNER') || $roles->intersect($allowed)->isNotEmpty(),403);
    }

    private function hasRole(int $userId,string $roleCode,int $institutionId): bool
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$userId)->where('r.code',$roleCode)->where('r.status','active')->where('ur.institution_id',$institutionId)->where('ur.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))->exists();
    }
}
