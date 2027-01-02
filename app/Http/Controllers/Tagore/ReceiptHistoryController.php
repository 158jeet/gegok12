<?php
namespace App\Http\Controllers\Tagore;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
class ReceiptHistoryController extends Controller {
 public function index(Request $request): View {
  $uid=(int)$request->user()->id;
  $roles=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')->where('ur.user_id',$uid)->where('ur.status','active')->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))->pluck('r.code')->unique();
  abort_unless($roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty(),403);
  $ids=DB::table('tagore_institutions')->where('status','active')->when(!$roles->contains('OWNER'),fn($q)=>$q->whereIn('id',DB::table('tagore_user_roles')->where('user_id',$uid)->where('status','active')->whereNotNull('institution_id')->where(fn($s)=>$s->whereNull('start_date')->orWhereDate('start_date','<=',today()))->where(fn($s)=>$s->whereNull('end_date')->orWhereDate('end_date','>=',today()))->pluck('institution_id')))->pluck('id')->all();
  $filters=$request->validate(['q'=>['nullable','string','max:100'],'from'=>['nullable','date'],'to'=>['nullable','date','after_or_equal:from']]);
  $history=DB::table('tagore_audit_events as a')->join('tagore_payments as p','p.id','=','a.entity_id')->join('users as s','s.id','=','p.student_id')->leftJoin('users as actor','actor.id','=','a.user_id')->leftJoin('tagore_institutions as i','i.id','=','a.institution_id')->where('a.entity_type','tagore_payments')->where('a.action','PAYMENT_RECEIPT_REPRINTED')->whereIn('a.institution_id',$ids)
   ->when($filters['from']??null,fn($q,$v)=>$q->whereDate('a.created_at','>=',$v))->when($filters['to']??null,fn($q,$v)=>$q->whereDate('a.created_at','<=',$v))
   ->when($filters['q']??null,function($q,$v){$n='%'.$v.'%';$q->where(fn($w)=>$w->where('p.receipt_no','like',$n)->orWhere('s.name','like',$n)->orWhere('actor.name','like',$n)->orWhere('p.reference_number','like',$n));})
   ->select('a.id as audit_id','a.created_at as reprinted_at','p.id as payment_id','p.receipt_no','p.amount','p.payment_mode','p.reference_number','s.name as student_name','actor.name as actor_name','i.display_name as institution_name')->orderByDesc('a.created_at')->paginate(30)->withQueryString();
  return view('tagore.fees.receipt-history',compact('roles','history','filters'));
 }
}