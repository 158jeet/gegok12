<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->orderBy('display_name')->get(['id','display_name']);
        $vendors=DB::table('tagore_inventory_vendors')->whereIn('institution_id',$ids)->where('status','active')->orderBy('name')->get();
        $items=DB::table('tagore_inventory_items')->whereIn('institution_id',$ids)->orderBy('name')->limit(500)->get();
        $stocktakeItems=DB::table('tagore_inventory_items')->whereIn('institution_id',$ids)
            ->where('status','active')->orderBy('institution_id')->orderBy('name')->get();
        $orders=DB::table('tagore_inventory_purchase_orders')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $expenses=DB::table('tagore_expense_claims')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $assets=DB::table('tagore_assets')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $lowStockItems=$items->filter(fn($item)=>(float)$item->reorder_level>0 && (float)$item->quantity<=(float)$item->reorder_level)->values();
        $valuation=(float)DB::table('tagore_inventory_items')->whereIn('institution_id',$ids)->selectRaw('COALESCE(SUM(quantity * unit_cost),0) as total')->value('total');
        $poLines=DB::table('tagore_inventory_purchase_order_items as line')
            ->join('tagore_inventory_purchase_orders as po','po.id','=','line.purchase_order_id')
            ->join('tagore_inventory_items as item','item.id','=','line.inventory_item_id')
            ->whereIn('po.institution_id',$ids)->whereIn('po.status',['approved','partial'])
            ->orderBy('po.id')->orderBy('line.id')
            ->get(['line.id as purchase_order_item_id','line.purchase_order_id','line.ordered_quantity','line.received_quantity','line.unit_cost','item.name as item_name','po.po_no','po.institution_id']);
        $goodsReceipts=DB::table('tagore_inventory_goods_receipts')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $stocktakes=DB::table('tagore_inventory_stocktakes as s')
            ->leftJoinSub(DB::table('tagore_inventory_stocktake_lines')
                ->selectRaw('stocktake_id, COUNT(*) as line_count, COALESCE(SUM(variance_value),0) as variance_value')
                ->groupBy('stocktake_id'),'lines',function($join){$join->on('lines.stocktake_id','=','s.id');})
            ->whereIn('s.institution_id',$ids)->orderByDesc('s.id')->limit(100)
            ->get(['s.*',DB::raw('COALESCE(lines.line_count,0) as line_count'),DB::raw('COALESCE(lines.variance_value,0) as variance_value')]);
        $financeAccounts=DB::table('tagore_finance_accounts')->whereIn('institution_id',$ids)->where('status','active')->orderBy('institution_id')->orderBy('code')->get();
        $financeMappings=DB::table('tagore_inventory_finance_mappings')->whereIn('institution_id',$ids)->get()->keyBy('institution_id');
        $canManageFinanceMapping=$roles->contains('OWNER') || $roles->contains('ACCOUNTS');
        $currentUserId=(int)$request->user()->id;
        return view('tagore.inventory.index',compact('institutions','vendors','items','stocktakeItems','orders','expenses','assets','lowStockItems','valuation','poLines','goodsReceipts','stocktakes','financeAccounts','financeMappings','canManageFinanceMapping','currentUserId'));
    }

    public function vendor(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','phone'=>'nullable|string|max:30','email'=>'nullable|email|max:190','address'=>'nullable|string|max:2000','gstin'=>'nullable|string|max:30']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_inventory_vendors')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Vendor added.');
    }

    public function item(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','sku'=>'nullable|string|max:100','category'=>'nullable|string|max:100','unit'=>'nullable|string|max:30','reorder_level'=>'numeric|min:0','unit_cost'=>'numeric|min:0','vendor_id'=>'nullable|integer']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        if (!empty($d['vendor_id'])) abort_unless(DB::table('tagore_inventory_vendors')->where('id',$d['vendor_id'])->where('institution_id',$d['institution_id'])->exists(),422,'Vendor is outside the institution.');
        DB::table('tagore_inventory_items')->insert($d+['quantity'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Inventory item added.');
    }

    public function movement(Request $request,InventoryService $service)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','item_id'=>'required|integer','quantity'=>'required|numeric|min:0','type'=>'required|in:in,out,issue,return,adjust','notes'=>'nullable|string|max:2000']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $service->moveStock((int)$d['institution_id'],(int)$d['item_id'],(float)$d['quantity'],$d['type'],(int)$request->user()->id,$d['notes']??null);
        return back()->with('success','Stock movement recorded.');
    }

    public function purchaseOrder(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','vendor_id'=>'required|integer','items_json'=>'required|json']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_unless(DB::table('tagore_inventory_vendors')->where('id',$d['vendor_id'])->where('institution_id',$d['institution_id'])->exists(),422,'Vendor is outside the institution.');
        $items=json_decode($d['items_json'],true); abort_unless(is_array($items) && $items,422);
        $total=0;
        foreach($items as $line){
            $qty=(float)($line['quantity']??0); $cost=(float)($line['unit_cost']??0); $itemId=(int)($line['item_id']??0);
            abort_if($qty<=0 || $cost<0 || $itemId<=0,422,'Invalid purchase order line.');
            $valid=DB::table('tagore_inventory_items')->where('id',$itemId)->where('institution_id',$d['institution_id'])->exists();
            abort_unless($valid,422,'Purchase order item is outside the institution.');
            $total += $qty*$cost;
        }
        $poId=DB::transaction(function() use($d,$items,$total,$request){
            $poId=DB::table('tagore_inventory_purchase_orders')->insertGetId([
                'institution_id'=>$d['institution_id'],'vendor_id'=>$d['vendor_id'],
                'po_no'=>'PO-'.$d['institution_id'].'-'.now()->format('YmdHis').'-'.random_int(100,999),
                'order_date'=>today(),'total_amount'=>round($total,2),'status'=>'draft','created_by'=>$request->user()->id,
                'created_at'=>now(),'updated_at'=>now()
            ]);
            foreach($items as $line){
                DB::table('tagore_inventory_purchase_order_items')->insert([
                    'purchase_order_id'=>$poId,'inventory_item_id'=>(int)$line['item_id'],
                    'ordered_quantity'=>(float)$line['quantity'],'received_quantity'=>0,
                    'unit_cost'=>(float)$line['unit_cost'],'line_total'=>round((float)$line['quantity']*(float)$line['unit_cost'],2),
                    'created_at'=>now(),'updated_at'=>now()
                ]);
            }
            return $poId;
        });
        return back()->with('success','Purchase order created (#'.$poId.').');
    }

    public function approvePurchaseOrder(Request $request,int $id)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        DB::transaction(function() use($id,$ids,$request) {
            $po=DB::table('tagore_inventory_purchase_orders')->where('id',$id)->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($po,404);
            abort_unless($po->status==='draft',422,'Only draft purchase orders can be approved.');
            abort_if($po->created_by && (int)$po->created_by===(int)$request->user()->id,403,'A purchase order creator cannot approve their own order.');
            DB::table('tagore_inventory_purchase_orders')->where('id',$id)->update(['status'=>'approved','approved_by'=>$request->user()->id,'approved_at'=>now(),'updated_at'=>now()]);
        },3);
        return back()->with('success','Purchase order approved.');
    }

    public function receivePurchaseOrder(Request $request,int $id,InventoryService $service)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        $po=DB::table('tagore_inventory_purchase_orders')->where('id',$id)->whereIn('institution_id',$ids)->first(); abort_unless($po,404);
        $data=$request->validate(['lines_json'=>'required|json','client_reference'=>'required|string|max:100','notes'=>'nullable|string|max:2000']);
        $lines=json_decode($data['lines_json'],true); abort_unless(is_array($lines),422,'Goods receipt lines must be a JSON array.');
        $lines=Validator::make(['lines'=>$lines],[
            'lines'=>['required','array','min:1','max:100'],
            'lines.*.purchase_order_item_id'=>['required','integer','distinct'],
            'lines.*.received_quantity'=>['required','numeric','gt:0'],
            'lines.*.unit_cost'=>['nullable','numeric','min:0'],
        ])->validate()['lines'];
        $grnId=$service->receivePurchaseOrder($id,(int)$po->institution_id,(int)$request->user()->id,$lines,$data['client_reference']??null,$data['notes']??null);
        return back()->with('success','Goods receipt recorded (#'.$grnId.'). Stock and PO balances updated.');
    }

    public function saveFinanceMapping(Request $request)
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS'),403);
        $data=$request->validate([
            'institution_id'=>'required|integer',
            'inventory_asset_account_id'=>'required|integer',
            'inventory_adjustment_account_id'=>'required|integer|different:inventory_asset_account_id',
        ]);
        $institutionId=(int)$data['institution_id'];
        abort_unless(in_array($institutionId,$ids,true),403);
        $assetAccount=DB::table('tagore_finance_accounts')->where('id',$data['inventory_asset_account_id'])
            ->where('institution_id',$institutionId)->where('status','active')->first();
        $adjustmentAccount=DB::table('tagore_finance_accounts')->where('id',$data['inventory_adjustment_account_id'])
            ->where('institution_id',$institutionId)->where('status','active')->first();
        abort_unless($assetAccount && $assetAccount->account_type==='asset' && $assetAccount->normal_balance==='debit',422,
            'Inventory value must map to an active debit-normal asset account in the selected institution.');
        abort_unless($adjustmentAccount && $adjustmentAccount->account_type==='expense' && $adjustmentAccount->normal_balance==='debit',422,
            'Inventory adjustment must map to an active debit-normal expense account in the selected institution.');

        DB::transaction(function() use($request,$institutionId,$data){
            $existing=DB::table('tagore_inventory_finance_mappings')->where('institution_id',$institutionId)->lockForUpdate()->first();
            $values=[
                'inventory_asset_account_id'=>$data['inventory_asset_account_id'],
                'inventory_adjustment_account_id'=>$data['inventory_adjustment_account_id'],
                'updated_by'=>$request->user()->id,
                'updated_at'=>now(),
            ];
            if($existing){
                DB::table('tagore_inventory_finance_mappings')->where('id',$existing->id)->update($values);
                $mappingId=(int)$existing->id;
                $oldAssetId=(int)$existing->inventory_asset_account_id;
                $oldAdjustmentId=(int)$existing->inventory_adjustment_account_id;
            }else{
                $mappingId=DB::table('tagore_inventory_finance_mappings')->insertGetId($values+[
                    'institution_id'=>$institutionId,'created_by'=>$request->user()->id,'created_at'=>now(),
                ]);
                $oldAssetId=null;
                $oldAdjustmentId=null;
            }
            DB::table('tagore_inventory_finance_mapping_events')->insert([
                'mapping_id'=>$mappingId,'institution_id'=>$institutionId,
                'old_inventory_asset_account_id'=>$oldAssetId,
                'new_inventory_asset_account_id'=>$data['inventory_asset_account_id'],
                'old_inventory_adjustment_account_id'=>$oldAdjustmentId,
                'new_inventory_adjustment_account_id'=>$data['inventory_adjustment_account_id'],
                'changed_by'=>$request->user()->id,'created_at'=>now(),
            ]);
        },3);

        return back()->with('success','Inventory finance mapping saved with an audit history.');
    }

    public function createStocktake(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate([
            'institution_id'=>'required|integer','reference'=>'required|string|max:100',
            'counted_on'=>'required|date|before_or_equal:today','notes'=>'nullable|string|max:2000',
            'counts'=>'required|array|min:1','counts.*'=>'required|numeric|min:0',
        ]);
        $institutionId=(int)$d['institution_id'];
        abort_unless(in_array($institutionId,$ids,true),403);
        $reference=trim($d['reference']);
        $stocktakeId=DB::transaction(function()use($d,$institutionId,$reference,$request){
            abort_if(DB::table('tagore_inventory_stocktakes')->where('institution_id',$institutionId)->where('reference',$reference)->exists(),422,'This stocktake reference already exists for the institution.');
            $items=DB::table('tagore_inventory_items')->where('institution_id',$institutionId)
                ->where('status','active')->orderBy('id')->lockForUpdate()->get();
            abort_if($items->isEmpty(),422,'There are no active inventory items to count.');
            $submittedIds=array_map('intval',array_keys($d['counts']));
            $expectedIds=$items->pluck('id')->map(fn($id)=>(int)$id)->all();
            sort($submittedIds); sort($expectedIds);
            abort_unless($submittedIds===$expectedIds,422,'Count every active item in the selected institution. Refresh the page if the item list changed.');
            $id=DB::table('tagore_inventory_stocktakes')->insertGetId([
                'institution_id'=>$institutionId,'reference'=>$reference,'counted_on'=>$d['counted_on'],
                'status'=>'draft','notes'=>$d['notes']??null,'created_by'=>$request->user()->id,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($items as $item){
                $counted=round((float)$d['counts'][$item->id],3);
                $expected=round((float)$item->quantity,3);
                $variance=round($counted-$expected,3);
                DB::table('tagore_inventory_stocktake_lines')->insert([
                    'stocktake_id'=>$id,'institution_id'=>$institutionId,'inventory_item_id'=>$item->id,
                    'expected_quantity'=>$expected,'counted_quantity'=>$counted,'variance_quantity'=>$variance,
                    'unit_cost'=>round((float)$item->unit_cost,2),'variance_value'=>round($variance*(float)$item->unit_cost,2),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            return $id;
        },3);
        return back()->with('success','Stocktake draft #'.$stocktakeId.' saved. A different authorised user must post it after review.');
    }

    public function postStocktake(Request $request,int $id)
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        $financeJournalId=DB::transaction(function()use($id,$ids,$request){
            $stocktake=DB::table('tagore_inventory_stocktakes')->where('id',$id)->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($stocktake,404);
            abort_unless($stocktake->status==='draft',422,'Only draft stocktakes can be posted.');
            abort_if((int)$stocktake->created_by===(int)$request->user()->id,403,'The stocktake creator cannot approve their own count.');
            $lines=DB::table('tagore_inventory_stocktake_lines')->where('stocktake_id',$id)
                ->where('institution_id',$stocktake->institution_id)->orderBy('inventory_item_id')->lockForUpdate()->get();
            abort_if($lines->isEmpty(),422,'The stocktake has no count lines.');
            $activeCount=DB::table('tagore_inventory_items')->where('institution_id',$stocktake->institution_id)->where('status','active')->count();
            abort_unless($activeCount===$lines->count(),409,'The active inventory list changed after this stocktake was drafted. Create a new count.');
            $lockedItems=[];
            foreach($lines as $line){
                $item=DB::table('tagore_inventory_items')->where('id',$line->inventory_item_id)
                    ->where('institution_id',$stocktake->institution_id)->lockForUpdate()->first();
                abort_unless($item && $item->status==='active',409,'A counted inventory item is no longer active in this institution.');
                abort_unless(abs((float)$item->quantity-(float)$line->expected_quantity)<=0.0005,409,
                    'Stock changed after the count was drafted. Create a fresh stocktake before posting.');
                $lockedItems[(int)$item->id]=$item;
            }
            $financeJournalId=$this->postStocktakeFinanceJournal($stocktake,$lines,$request);

            foreach($lines as $line){
                $item=$lockedItems[(int)$line->inventory_item_id];
                DB::table('tagore_inventory_items')->where('id',$item->id)->update([
                    'quantity'=>$line->counted_quantity,'updated_at'=>now(),
                ]);
                if(abs((float)$line->variance_quantity)>0.0005){
                    DB::table('tagore_inventory_movements')->insert([
                        'institution_id'=>$stocktake->institution_id,'inventory_item_id'=>$item->id,
                        'movement_type'=>'adjust','quantity'=>abs((float)$line->variance_quantity),
                        'unit_cost'=>$line->unit_cost,'reference_type'=>'stocktake','reference_id'=>$id,
                        'performed_by'=>$request->user()->id,
                        'notes'=>'Stocktake '.$stocktake->reference.'; expected '.$line->expected_quantity.', counted '.$line->counted_quantity,
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
            }
            DB::table('tagore_inventory_stocktakes')->where('id',$id)->update([
                'status'=>'posted','posted_by'=>$request->user()->id,'posted_at'=>now(),
                'finance_journal_id'=>$financeJournalId,'updated_at'=>now(),
            ]);
            return $financeJournalId;
        },3);
        $message='Stocktake #'.$id.' posted. Counted balances and variance movements are now in the inventory ledger.';
        if($financeJournalId) $message.=' Balanced finance journal #'.$financeJournalId.' was posted.';
        return back()->with('success',$message);
    }

    private function postStocktakeFinanceJournal(object $stocktake, $lines, Request $request): ?int
    {
        $netVariance=round((float)$lines->sum('variance_value'),2);
        if(abs($netVariance)<0.01) return null;

        $mapping=DB::table('tagore_inventory_finance_mappings')
            ->where('institution_id',$stocktake->institution_id)->first();
        abort_unless($mapping,422,'Configure the institution inventory asset and adjustment accounts before posting a stocktake with a financial variance.');

        $accounts=DB::table('tagore_finance_accounts')->where('institution_id',$stocktake->institution_id)
            ->where('status','active')->whereIn('id',[
                $mapping->inventory_asset_account_id,
                $mapping->inventory_adjustment_account_id,
            ])->get()->keyBy('id');
        $asset=$accounts->get((int)$mapping->inventory_asset_account_id);
        $adjustment=$accounts->get((int)$mapping->inventory_adjustment_account_id);
        abort_unless($asset && $asset->account_type==='asset' && $asset->normal_balance==='debit'
            && $adjustment && $adjustment->account_type==='expense' && $adjustment->normal_balance==='debit',
            422,'Inventory finance mapping is inactive or has an invalid account type. No stock or ledger entry was posted.');

        $closedPeriod=DB::table('tagore_finance_periods')->where('institution_id',$stocktake->institution_id)
            ->where('status','closed')->whereDate('starts_on','<=',$stocktake->counted_on)
            ->whereDate('ends_on','>=',$stocktake->counted_on)->exists();
        abort_if($closedPeriod,422,'The stocktake date belongs to a closed accounting period.');

        $sourceKey='inventory-stocktake:'.$stocktake->id;
        abort_if(DB::table('tagore_finance_journals')->where('source_key',$sourceKey)->exists(),409,
            'A finance journal already exists for this stocktake. Reconcile the stocktake before retrying.');

        $journalId=DB::table('tagore_finance_journals')->insertGetId([
            'institution_id'=>$stocktake->institution_id,
            'voucher_no'=>'STK-'.$stocktake->institution_id.'-'.$stocktake->id,
            'voucher_type'=>'adjustment',
            'entry_date'=>$stocktake->counted_on,
            'narration'=>'Inventory stocktake variance '.$stocktake->reference,
            'status'=>'posted',
            'source_key'=>$sourceKey,
            'created_by'=>$request->user()->id,
            'posted_by'=>$request->user()->id,
            'posted_at'=>now(),
            'created_at'=>now(),
            'updated_at'=>now(),
        ]);

        $amount=abs($netVariance);
        $debitAccountId=$netVariance>0?(int)$asset->id:(int)$adjustment->id;
        $creditAccountId=$netVariance>0?(int)$adjustment->id:(int)$asset->id;
        DB::table('tagore_finance_journal_lines')->insert([
            'journal_id'=>$journalId,'account_id'=>$debitAccountId,
            'line_memo'=>'Inventory stocktake variance',
            'debit'=>$amount,'credit'=>0,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            'journal_id'=>$journalId,'account_id'=>$creditAccountId,
            'line_memo'=>'Inventory stocktake variance',
            'debit'=>0,'credit'=>$amount,'created_at'=>now(),'updated_at'=>now(),
        ]);

        return $journalId;
    }

    public function expense(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','expense_date'=>'required|date','department'=>'nullable|string|max:100','category'=>'required|string|max:100','description'=>'required|string|max:2000','amount'=>'required|numeric|min:0.01','vendor'=>'nullable|string|max:190']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_expense_claims')->insert($d+['submitted_by'=>$request->user()->id,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Expense submitted for approval.');
    }

    public function asset(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','asset_tag'=>'required|string|max:100','name'=>'required|string|max:190','category'=>'nullable|string|max:100','purchase_date'=>'nullable|date','cost'=>'numeric|min:0','department'=>'nullable|string|max:100','assigned_to'=>'nullable|integer']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        if (!empty($d['assigned_to'])) {
            $schoolId=(int)DB::table('tagore_institutions')->where('id',$d['institution_id'])->value('school_id');
            abort_unless(DB::table('users')->where('id',$d['assigned_to'])->where('school_id',$schoolId)->whereNull('deleted_at')->exists(),422,'Assigned user must belong to the selected institution.');
        }
        DB::table('tagore_assets')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Asset registered.');
    }

    public function decideExpense(Request $request,int $id,InventoryService $service)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403);
        $expense=DB::table('tagore_expense_claims')->where('id',$id)->whereIn('institution_id',$ids)->first(); abort_unless($expense,404);
        $d=$request->validate(['status'=>'required|in:approved,rejected','notes'=>'nullable|string|max:2000']);
        $service->approveExpense($id,(int)$expense->institution_id,(int)$request->user()->id,$d['status'],$d['notes']??null);
        return back()->with('success','Expense decision saved.');
    }

    private function authorizeModule($roles): void { abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','ACCOUNTS'])->isNotEmpty(),403); }

    private function context(Request $request): array
    {
        $userId=(int)$request->user()->id;
        $assignments=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$userId)->where('ur.status','active')->where('r.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()));
        $roles=(clone $assignments)->pluck('r.code')->unique()->values();
        $hasGlobalOwner=(clone $assignments)->whereNull('ur.institution_id')->where('r.code','OWNER')->exists();
        $hasGlobalAccounts=(clone $assignments)->whereNull('ur.institution_id')->where('r.code','ACCOUNTS')->exists();
        if (!$hasGlobalOwner) $roles=$roles->reject(fn($code)=>$code==='OWNER')->values();
        if ($hasGlobalOwner || $hasGlobalAccounts) {
            $ids=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($id)=>(int)$id)->all();
        } else {
            $ids=(clone $assignments)->whereNotNull('ur.institution_id')->whereIn('r.code',['PRINCIPAL','ACCOUNTS'])
                ->pluck('ur.institution_id')->map(fn($id)=>(int)$id)->unique()->values()->all();
        }
        return [$roles,$ids];
    }
}
