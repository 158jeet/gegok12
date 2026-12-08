<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DeviceIntegrationController extends Controller
{
    public function index(Request $request)
    {
        [$roles,$ids]=$this->scope($request);
        $this->allow($roles,['OWNER','ACCOUNTS','HR']);
        $devices=DB::table('tagore_device_integrations')->whereIn('institution_id',$ids)->orderByDesc('created_at')->get();
        $punches=DB::table('tagore_device_biometric_punches as p')->join('tagore_institutions as i','i.id','=','p.institution_id')
            ->leftJoin('users as u','u.id','=','p.mapped_user_id')->leftJoin('tagore_device_integrations as d','d.id','=','p.device_id')
            ->whereIn('p.institution_id',$ids)->orderByDesc('p.punched_at')->limit(200)
            ->get(['p.*','i.display_name as institution_name','u.name as mapped_user_name','d.device_name']);
        $locations=DB::table('tagore_device_vehicle_locations as l')->join('tagore_transport_vehicles as v','v.id','=','l.vehicle_id')
            ->leftJoin('tagore_device_integrations as d','d.id','=','l.device_id')->whereIn('l.institution_id',$ids)
            ->orderByDesc('l.observed_at')->limit(100)->get(['l.*','v.registration_no','d.device_name']);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->whereNull('deleted_at')->orderBy('display_name')->get(['id','display_name','school_id']);
        $schoolIds=DB::table('tagore_institutions')->whereIn('id',$ids)->pluck('school_id')->filter()->unique()->values()->all();
        $staff=DB::table('users as u')->join('tagore_user_roles as ur','ur.user_id','=','u.id')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->whereIn('ur.institution_id',$ids)->whereIn('u.school_id',$schoolIds)->where('u.status','active')->whereNull('u.deleted_at')->where('ur.status','active')->where('r.status','active')
            ->whereIn('r.code',['TEACHER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','CASHIER','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','TRANSPORT_INCHARGE'])
            ->orderBy('u.name')->limit(500)->distinct()->get(['u.id','u.name','u.school_id','ur.institution_id']);
        return view('tagore.device-integrations.index',compact('roles','devices','punches','locations','institutions','staff'));
    }

    public function store(Request $request)
    {
        [$roles,$ids]=$this->scope($request);
        abort_unless($roles->contains('OWNER'),403);
        $d=$request->validate([
            'institution_id'=>'required|integer','device_code'=>'required|string|max:80|regex:/^[A-Za-z0-9._-]+$/',
            'device_name'=>'required|string|max:160','device_type'=>'required|in:biometric,vehicle_gps',
        ]);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_if(DB::table('tagore_device_integrations')->where('device_code',$d['device_code'])->exists(),422,'Device code is already registered.');
        $secret=bin2hex(random_bytes(32));
        DB::table('tagore_device_integrations')->insert([
            'institution_id'=>$d['institution_id'],'device_code'=>$d['device_code'],'device_name'=>$d['device_name'],
            'device_type'=>$d['device_type'],'secret_encrypted'=>Crypt::encryptString($secret),
            'secret_hash'=>hash('sha256',$secret),'status'=>'active','created_by'=>$request->user()->id,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return redirect()->route('tagore.device-integrations.index')->with('device_secret',$secret)->with('device_code',$d['device_code'])
            ->with('success','Device registered. Copy the signing secret now; it is not shown again.');
    }

    public function rotateSecret(Request $request,int $deviceId)
    {
        [$roles,$ids]=$this->scope($request); abort_unless($roles->contains('OWNER'),403);
        $secret=bin2hex(random_bytes(32));
        $device=DB::table('tagore_device_integrations')->where('id',$deviceId)->whereIn('institution_id',$ids)->where('status','active')->first();
        abort_unless($device,404);
        DB::table('tagore_device_integrations')->where('id',$deviceId)->update([
            'secret_encrypted'=>Crypt::encryptString($secret),'secret_hash'=>hash('sha256',$secret),'updated_at'=>now(),
        ]);
        return redirect()->route('tagore.device-integrations.index')->with('device_secret',$secret)->with('device_code',$device->device_code)
            ->with('success','Device secret rotated. The previous secret is now invalid; copy the new secret now.');
    }

    public function revoke(Request $request,int $deviceId)
    {
        [$roles,$ids]=$this->scope($request); abort_unless($roles->contains('OWNER'),403);
        $updated=DB::table('tagore_device_integrations')->where('id',$deviceId)->whereIn('institution_id',$ids)->where('status','active')
            ->update(['status'=>'revoked','revoked_by'=>$request->user()->id,'revoked_at'=>now(),'updated_at'=>now()]);
        abort_unless($updated===1,404);
        return back()->with('success','Device revoked. Further signed events will be refused.');
    }

    public function ingest(Request $request,string $deviceCode): JsonResponse
    {
        $device=DB::table('tagore_device_integrations')->where('device_code',$deviceCode)->where('status','active')->first();
        if(!$device) return response()->json(['accepted'=>false,'message'=>'Unknown or revoked device.'],404);
        $timestamp=(string)$request->header('X-Tagore-Timestamp','');
        $signature=strtolower(trim((string)$request->header('X-Tagore-Signature','')));
        $eventKey=trim((string)$request->header('Idempotency-Key',''));
        $raw=$request->getContent();
        if(!$request->isJson()) return response()->json(['accepted'=>false,'message'=>'Content-Type must be application/json.'],415);
        if(strlen($raw)>16384) return response()->json(['accepted'=>false,'message'=>'Device event payload exceeds the 16 KB limit.'],413);
        if(!ctype_digit($timestamp) || abs(now()->timestamp-(int)$timestamp)>300)
            return response()->json(['accepted'=>false,'message'=>'Missing or stale request timestamp.'],401);
        if($eventKey==='' || strlen($eventKey)>128 || !preg_match('/^[A-Za-z0-9._:-]+$/',$eventKey))
            return response()->json(['accepted'=>false,'message'=>'A valid Idempotency-Key header is required.'],422);
        try { $secret=Crypt::decryptString($device->secret_encrypted); }
        catch (\Throwable $e) { return response()->json(['accepted'=>false,'message'=>'Device signing key is unavailable.'],503); }
        if(!hash_equals((string)$device->secret_hash,hash('sha256',$secret)))
            return response()->json(['accepted'=>false,'message'=>'Device signing key integrity check failed.'],503);
        $expected=hash_hmac('sha256',$timestamp.'.'.$raw,$secret);
        if(!hash_equals($expected,$signature))
            return response()->json(['accepted'=>false,'message'=>'Invalid device signature.'],401);
        $payload=json_decode($raw,true);
        if(!is_array($payload)) return response()->json(['accepted'=>false,'message'=>'Request body must be a JSON object.'],422);

        $rules=$device->device_type==='biometric'
            ? ['employee_code'=>'required|string|max:80','punched_at'=>'required|date','direction'=>'nullable|in:in,out,unknown']
            : ['vehicle_code'=>'required|string|max:80','latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','speed_kph'=>'nullable|numeric|min:0|max:250','observed_at'=>'required|date'];
        $validator=Validator::make($payload,$rules);
        if($validator->fails()) return response()->json(['accepted'=>false,'errors'=>$validator->errors()],422);

        $vehicle=null;
        if($device->device_type==='vehicle_gps'){
            $vehicle=DB::table('tagore_transport_vehicles')->where('institution_id',$device->institution_id)
                ->where('registration_no',$payload['vehicle_code'])->where('status','active')->first();
            if(!$vehicle) return response()->json(['accepted'=>false,'message'=>'Vehicle code is not mapped to an active vehicle in this institution.'],422);
        }

        $payloadHash=hash('sha256',$raw);
        try {
            $result=DB::transaction(function()use($device,$eventKey,$payload,$payloadHash,$vehicle,$request){
                DB::table('tagore_device_integrations')->where('id',$device->id)->lockForUpdate()->first();
                $existing=DB::table('tagore_device_ingestion_events')->where('device_id',$device->id)->where('event_key',$eventKey)->lockForUpdate()->first();
                if($existing){
                    if(hash_equals($existing->payload_hash,$payloadHash)) return ['duplicate'=>true,'event_id'=>(int)$existing->id];
                    throw ValidationException::withMessages(['idempotency'=>'Idempotency key was already used for a different payload.']);
                }
                $eventType=$device->device_type==='biometric'?'biometric_punch':'vehicle_location';
                if($device->device_type==='biometric'){
                    $punchedAt=Carbon::parse($payload['punched_at']);
                    $direction=$payload['direction']??'unknown';
                    $naturalDuplicate=DB::table('tagore_device_biometric_punches')->where('device_id',$device->id)
                        ->where('employee_code',$payload['employee_code'])->where('punched_at',$punchedAt)
                        ->where('direction',$direction)->exists();
                } else {
                    $observedAt=Carbon::parse($payload['observed_at']);
                    $naturalDuplicate=DB::table('tagore_device_vehicle_locations')->where('device_id',$device->id)
                        ->where('vehicle_id',$vehicle->id)->where('observed_at',$observedAt)
                        ->where('latitude',$payload['latitude'])->where('longitude',$payload['longitude'])->exists();
                }
                $eventId=DB::table('tagore_device_ingestion_events')->insertGetId([
                    'device_id'=>$device->id,'event_key'=>$eventKey,'event_type'=>$eventType,'payload_hash'=>$payloadHash,
                    'payload_json'=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'status'=>$naturalDuplicate?'duplicate':'accepted',
                    'result_note'=>$naturalDuplicate?'Natural event duplicate; source row not inserted.':null,
                    'processed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
                ]);
                if(!$naturalDuplicate && $device->device_type==='biometric'){
                    DB::table('tagore_device_biometric_punches')->insert([
                        'institution_id'=>$device->institution_id,'device_id'=>$device->id,'event_id'=>$eventId,
                        'employee_code'=>$payload['employee_code'],'punched_at'=>$punchedAt,
                        'direction'=>$direction,'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
                    ]);
                } elseif(!$naturalDuplicate) {
                    DB::table('tagore_device_vehicle_locations')->insert([
                        'institution_id'=>$device->institution_id,'device_id'=>$device->id,'event_id'=>$eventId,
                        'vehicle_id'=>$vehicle->id,'latitude'=>$payload['latitude'],'longitude'=>$payload['longitude'],
                        'speed_kph'=>$payload['speed_kph']??null,'observed_at'=>$observedAt,
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
                DB::table('tagore_device_integrations')->where('id',$device->id)->update(['last_seen_at'=>now(),'updated_at'=>now()]);
                return ['duplicate'=>$naturalDuplicate,'event_id'=>$eventId];
            });
        } catch (ValidationException $e) {
            return response()->json(['accepted'=>false,'message'=>'Idempotency key was already used for a different payload.','errors'=>$e->errors()],409);
        }
        return response()->json(['accepted'=>true,'duplicate'=>$result['duplicate'],'event_id'=>$result['event_id']],$result['duplicate']?200:202);
    }

    public function reconcilePunch(Request $request,int $punchId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','HR']);
        $d=$request->validate(['user_id'=>'required|integer','note'=>'nullable|string|max:500']);
        DB::transaction(function()use($punchId,$ids,$d,$request){
            $punch=DB::table('tagore_device_biometric_punches')->where('id',$punchId)->whereIn('institution_id',$ids)->lockForUpdate()->first();
            abort_unless($punch,404);
            abort_unless($punch->status==='pending',422,'Only pending biometric punches can be reconciled.');
            abort_unless(DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')->join('users as u','u.id','=','ur.user_id')->join('tagore_institutions as i','i.id','=','ur.institution_id')->where('ur.user_id',$d['user_id'])->where('ur.institution_id',$punch->institution_id)->whereColumn('u.school_id','i.school_id')->where('ur.status','active')->where('r.status','active')->where('u.status','active')->whereNull('u.deleted_at')->exists(),422,'Employee must be an active user with an active role assignment in this institution.');
            DB::table('tagore_device_biometric_punches')->where('id',$punchId)->update([
                'mapped_user_id'=>$d['user_id'],'status'=>'reconciled','reconciled_by'=>$request->user()->id,
                'reconciled_at'=>now(),'reconciliation_note'=>$d['note']??null,'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Biometric punch mapped to the employee. It remains a reconciled source event for attendance processing.');
    }

    public function ignorePunch(Request $request,int $punchId)
    {
        [$roles,$ids]=$this->scope($request); $this->allow($roles,['OWNER','HR']);
        $d=$request->validate(['note'=>'required|string|max:500']);
        $updated=DB::table('tagore_device_biometric_punches')->where('id',$punchId)->whereIn('institution_id',$ids)->where('status','pending')
            ->update(['status'=>'ignored','reconciled_by'=>$request->user()->id,'reconciled_at'=>now(),'reconciliation_note'=>$d['note'],'updated_at'=>now()]);
        abort_unless($updated===1,404);
        return back()->with('success','Biometric punch marked ignored with a reason.');
    }

    private function scope(Request $request): array
    {
        $roles=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')->where('r.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique()->values();
        if($roles->contains('OWNER')||$roles->contains('ACCOUNTS')) $ids=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($id)=>(int)$id)->all();
        else $ids=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')->where('r.status','active')->whereNotNull('ur.institution_id')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('ur.institution_id')->map(fn($id)=>(int)$id)->unique()->values()->all();
        return [$roles,$ids];
    }

    private function allow($roles,array $allowed): void
    {
        abort_unless($roles->contains('OWNER')||$roles->intersect($allowed)->isNotEmpty(),403);
    }
}
