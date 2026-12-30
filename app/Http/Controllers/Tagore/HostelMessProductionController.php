<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HostelMessProductionController extends Controller
{
    private function scope(Request $request): array
    {
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique();
        abort_unless($roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','ACCOUNTS'])->isNotEmpty(),403);
        $groupWide=$roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty();
        $ids=$groupWide
            ? DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($v)=>(int)$v)->all()
            : DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
                ->where('ur.user_id',$request->user()->id)->where('ur.status','active')
                ->whereIn('r.code',['PRINCIPAL','BRANCH_ADMIN','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'])
                ->whereNotNull('ur.institution_id')
                ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
                ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
                ->pluck('ur.institution_id')->map(fn($v)=>(int)$v)->unique()->values()->all();
        abort_if(!$ids,403);
        return [$roles,$ids];
    }

    public function index(Request $request): View
    {
        [$roles,$ids]=$this->scope($request);
        $institutionId=(int)$request->query('institution_id',$ids[0]);
        abort_unless(in_array($institutionId,$ids,true),403);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->orderBy('display_name')->get(['id','display_name']);
        $items=DB::table('tagore_hostel_mess_stock_items')->where('institution_id',$institutionId)->where('status','active')->orderBy('name')->get();
        $recipes=DB::table('tagore_hostel_mess_recipes')->where('institution_id',$institutionId)->orderBy('name')->get();
        $lines=DB::table('tagore_hostel_mess_recipe_lines as l')->join('tagore_hostel_mess_recipes as r','r.id','=','l.recipe_id')
            ->join('tagore_hostel_mess_stock_items as i','i.id','=','l.stock_item_id')->where('r.institution_id',$institutionId)
            ->orderBy('r.name')->get(['l.*','r.name as recipe_name','i.name as item_name','i.unit']);
        $runs=DB::table('tagore_hostel_mess_production_runs as p')->join('tagore_hostel_mess_recipes as r','r.id','=','p.recipe_id')
            ->join('users as u','u.id','=','p.recorded_by')->where('p.institution_id',$institutionId)->orderByDesc('p.production_date')->orderByDesc('p.id')->limit(60)
            ->get(['p.*','r.name as recipe_name','u.name as recorder_name']);
        return view('tagore.hostel-mess-production.index',compact('roles','ids','institutionId','institutions','items','recipes','lines','runs'));
    }

    public function storeRecipe(Request $request)
    {
        [$roles,$ids]=$this->scope($request);
        abort_unless($roles->intersect(['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','MESS_INCHARGE'])->isNotEmpty(),403);
        $request->merge(['lines'=>collect($request->input('lines',[]))->filter(fn($line)=>filled($line['stock_item_id']??null) && filled($line['quantity_per_batch']??null))->values()->all()]);
        $d=$request->validate([
            'institution_id'=>'required|integer','name'=>'required|string|max:160','meal_slot'=>'required|in:breakfast,lunch,evening_snacks,dinner',
            'serving_unit'=>'required|string|max:40','base_servings'=>'required|integer|min:1|max:100000',
            'lines'=>'required|array|min:1|max:100','lines.*.stock_item_id'=>'required|integer|distinct',
            'lines.*.quantity_per_batch'=>'required|numeric|min:0.001|max:1000000',
        ]);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::transaction(function()use($d,$request){
            abort_if(DB::table('tagore_hostel_mess_recipes')->where('institution_id',$d['institution_id'])->whereRaw('LOWER(name)=?', [mb_strtolower(trim($d['name']))])->exists(),422,'A recipe with this name already exists in the institution.');
            foreach($d['lines'] as $line) abort_unless(DB::table('tagore_hostel_mess_stock_items')->where('id',$line['stock_item_id'])->where('institution_id',$d['institution_id'])->where('status','active')->exists(),422,'Recipe ingredients must be active stock items in the selected institution.');
            $id=DB::table('tagore_hostel_mess_recipes')->insertGetId([
                'institution_id'=>$d['institution_id'],'name'=>trim($d['name']),'meal_slot'=>$d['meal_slot'],
                'serving_unit'=>trim($d['serving_unit']),'base_servings'=>$d['base_servings'],'active'=>true,
                'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($d['lines'] as $line) DB::table('tagore_hostel_mess_recipe_lines')->insert([
                'recipe_id'=>$id,'stock_item_id'=>$line['stock_item_id'],'quantity_per_batch'=>$line['quantity_per_batch'],'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Recipe and ingredient quantities saved.');
    }

    public function produce(Request $request)
    {
        [$roles,$ids]=$this->scope($request);
        abort_unless($roles->intersect(['OWNER','PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','MESS_INCHARGE'])->isNotEmpty(),403);
        $d=$request->validate([
            'institution_id'=>'required|integer','recipe_id'=>'required|integer','production_date'=>'required|date',
            'servings'=>'required|integer|min:1|max:100000','client_reference'=>'required|string|max:100',
            'notes'=>'nullable|string|max:2000',
        ]);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::transaction(function()use($d,$request){
            $existing=DB::table('tagore_hostel_mess_production_runs')->where('institution_id',$d['institution_id'])->where('client_reference',trim($d['client_reference']))->exists();
            abort_if($existing,422,'This production reference has already been recorded.');
            $recipe=DB::table('tagore_hostel_mess_recipes')->where('id',$d['recipe_id'])->where('institution_id',$d['institution_id'])->where('active',true)->first();
            abort_unless($recipe,404);
            $lines=DB::table('tagore_hostel_mess_recipe_lines')->where('recipe_id',$recipe->id)->get();
            abort_if($lines->isEmpty(),422,'The recipe has no ingredients.');
            $cost=0.0;$deductions=[];
            foreach($lines as $line){
                $item=DB::table('tagore_hostel_mess_stock_items')->where('id',$line->stock_item_id)->where('institution_id',$d['institution_id'])->lockForUpdate()->first();
                abort_unless($item && $item->status==='active',422,'A recipe ingredient is no longer active.');
                $qty=round((float)$line->quantity_per_batch*((int)$d['servings']/(int)$recipe->base_servings),3);
                if($qty<=0 || (float)$item->quantity+0.0001<$qty) throw ValidationException::withMessages(['servings'=>'Insufficient stock for '.$item->name.'. No production was posted.']);
                $lineCost=round($qty*(float)$item->unit_cost,2);$cost+=$lineCost;
                $deductions[]=[$item,$qty,$lineCost];
            }
            $runId=DB::table('tagore_hostel_mess_production_runs')->insertGetId([
                'institution_id'=>$d['institution_id'],'recipe_id'=>$recipe->id,'production_date'=>$d['production_date'],
                'meal_slot'=>$recipe->meal_slot,'servings'=>$d['servings'],'total_cost'=>round($cost,2),
                'recorded_by'=>$request->user()->id,'client_reference'=>trim($d['client_reference']),'notes'=>$d['notes']??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($deductions as [$item,$qty,$lineCost]){
                DB::table('tagore_hostel_mess_stock_items')->where('id',$item->id)->update(['quantity'=>round((float)$item->quantity-$qty,3),'updated_at'=>now()]);
                DB::table('tagore_hostel_mess_stock_movements')->insert([
                    'institution_id'=>$d['institution_id'],'stock_item_id'=>$item->id,'movement_type'=>'consumed',
                    'quantity'=>$qty,'unit_cost'=>$item->unit_cost,'reference'=>'MEAL-RUN-'.$runId,'performed_by'=>$request->user()->id,
                    'notes'=>'Recipe '.$recipe->name.'; '.$d['servings'].' servings; cost INR '.$lineCost,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
        return back()->with('success','Meal production recorded; ingredient stock deducted atomically.');
    }
}
