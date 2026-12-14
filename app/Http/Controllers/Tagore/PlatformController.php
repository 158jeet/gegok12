<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class PlatformController extends Controller
{
    public function index(Request $request): View
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','COORDINATOR'])->isNotEmpty(),403);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->whereNull('deleted_at')->orderBy('display_name')->get(['id','display_name','school_id']);
        $alumni=DB::table('tagore_alumni_profiles as a')
            ->join('users as u','u.id','=','a.student_id')
            ->join('tagore_institutions as i','i.id','=','a.institution_id')
            ->whereIn('a.institution_id',$ids)->where('u.usergroup_id',6)->whereNull('u.deleted_at')
            ->orderByDesc('a.id')->limit(200)
            ->get(['a.*','u.name as student_name','i.display_name as institution_name']);
        $events=DB::table('tagore_alumni_events as e')
            ->join('tagore_institutions as i','i.id','=','e.institution_id')
            ->whereIn('e.institution_id',$ids)->orderByDesc('e.starts_at')->limit(100)
            ->select(['e.*','i.display_name as institution_name'])
            ->selectSub(function($query){$query->from('tagore_alumni_event_registrations as r')->selectRaw('COUNT(*)')->whereColumn('r.event_id','e.id');},'registrations_count')->get();
        $interactions=DB::table('tagore_alumni_interactions as x')
            ->join('tagore_alumni_profiles as a','a.id','=','x.alumni_profile_id')
            ->join('users as u','u.id','=','a.student_id')
            ->whereIn('x.institution_id',$ids)->orderByDesc('x.id')->limit(100)
            ->get(['x.*','u.name as student_name']);
        $eventRegistrations=DB::table('tagore_alumni_event_registrations as r')
            ->join('tagore_alumni_events as e','e.id','=','r.event_id')
            ->join('tagore_alumni_profiles as a','a.id','=','r.alumni_profile_id')
            ->join('users as u','u.id','=','a.student_id')
            ->whereIn('r.institution_id',$ids)->orderByDesc('r.id')->limit(200)
            ->get(['r.*','e.title as event_title','u.name as student_name']);
        $students=DB::table('users as u')
            ->join('student_academics as sa','sa.user_id','=','u.id')
            ->join('tagore_institutions as i','i.school_id','=','sa.school_id')
            ->whereIn('i.id',$ids)->where('u.usergroup_id',6)->where('u.status','active')->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->distinct()->orderBy('u.name')->limit(1000)->get(['u.id','u.name','i.id as institution_id','i.display_name as institution_name']);
        $plans=DB::table('tagore_fee_finance_plans')->whereIn('institution_id',$ids)->where('status','active')->get();
        $pages=DB::table('tagore_cms_pages')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $posts=DB::table('tagore_social_posts')->whereIn('institution_id',$ids)->orderByDesc('id')->limit(100)->get();
        $rules=DB::table('tagore_automation_rules')->whereIn('institution_id',$ids)->orderBy('name')->get();
        $integrations=DB::table('tagore_integration_configs')->whereIn('institution_id',$ids)->orderBy('name')->get();
        $creatives=DB::table('tagore_creative_templates')->whereIn('institution_id',$ids)->orderBy('name')->get();
        return view('tagore.platform.index',compact('institutions','alumni','events','interactions','eventRegistrations','students','plans','pages','posts','rules','integrations','creatives','roles'));
    }

    public function alumni(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate([
            'institution_id'=>'required|integer','student_id'=>'required|integer',
            'passout_year'=>'nullable|integer|min:1900|max:'.(now()->year+1),
            'course'=>'nullable|string|max:100','phone'=>'nullable|string|max:30',
            'email'=>'nullable|email|max:190','current_org'=>'nullable|string|max:190',
            'designation'=>'nullable|string|max:190','industry'=>'nullable|string|max:120',
            'city'=>'nullable|string|max:120','country'=>'nullable|string|max:120',
            'linkedin_url'=>'nullable|url|max:500','notes'=>'nullable|string|max:4000',
        ]);
        $institution=DB::table('tagore_institutions')->where('id',$d['institution_id'])->whereIn('id',$ids)
            ->where('status','active')->whereNull('deleted_at')->first();
        abort_unless($institution,403);
        $student=DB::table('users')->where('id',$d['student_id'])->where('usergroup_id',6)
            ->where('school_id',$institution->school_id)->where('status','active')->whereNull('deleted_at')->first();
        abort_unless($student,422,'Select an active student account from the same institution. Cross-institution alumni linking is not allowed.');
        abort_unless(DB::table('student_academics')->where('user_id',$student->id)->where('school_id',$institution->school_id)->whereNull('deleted_at')->exists(),422,'The student has no academic record in this institution.');
        if(!empty($d['passout_year'])) abort_if((int)$d['passout_year']>now()->year,422,'Pass-out year cannot be in the future.');

        DB::transaction(function() use($d,$request,$institution,$student){
            $existing=DB::table('tagore_alumni_profiles')->where('institution_id',$institution->id)
                ->where('student_id',$student->id)->lockForUpdate()->first();
            $values=[
                'passout_year'=>$d['passout_year']??null,'course'=>$d['course']??null,
                'phone'=>$d['phone']??null,'email'=>$d['email']??null,
                'current_org'=>$d['current_org']??null,'designation'=>$d['designation']??null,
                'industry'=>$d['industry']??null,'city'=>$d['city']??null,'country'=>$d['country']??null,
                'linkedin_url'=>$d['linkedin_url']??null,'notes'=>$d['notes']??null,'updated_at'=>now(),
            ];
            if($existing){
                DB::table('tagore_alumni_profiles')->where('id',$existing->id)->update($values);
                $profileId=$existing->id; $action='profile_updated';
            }else{
                $profileId=DB::table('tagore_alumni_profiles')->insertGetId($values+[
                    'institution_id'=>$institution->id,'student_id'=>$student->id,
                    'consent_status'=>'unknown','verification_status'=>'pending',
                    'created_at'=>now(),
                ]);
                $action='profile_created';
            }
            DB::table('tagore_alumni_interactions')->insert([
                'institution_id'=>$institution->id,'alumni_profile_id'=>$profileId,
                'interaction_type'=>'profile','subject'=>$action==='profile_created'?'Alumni profile created':'Alumni profile updated',
                'details'=>'Profile change recorded by an authorized institution administrator.',
                'status'=>'completed','created_by'=>$request->user()->id,
                'completed_by'=>$request->user()->id,'completed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success','Alumni profile saved and activity logged. Contact consent remains unchanged until explicitly recorded.');
    }

    public function verifyAlumni(Request $request,int $profileId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL']);
        $profile=DB::table('tagore_alumni_profiles')->where('id',$profileId)->whereIn('institution_id',$ids)->first();
        abort_unless($profile,404);
        DB::table('tagore_alumni_profiles')->where('id',$profileId)->update([
            'verification_status'=>'verified','verified_by'=>$request->user()->id,'verified_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_alumni_interactions')->insert([
            'institution_id'=>$profile->institution_id,'alumni_profile_id'=>$profileId,
            'interaction_type'=>'verification','subject'=>'Alumni identity verified',
            'details'=>'Verification approved by an authorized institution administrator.',
            'status'=>'completed','created_by'=>$request->user()->id,'completed_by'=>$request->user()->id,
            'completed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Alumni profile verified.');
    }

    public function updateAlumniConsent(Request $request,int $profileId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['consent_status'=>'required|in:opted_in,opted_out']);
        $profile=DB::table('tagore_alumni_profiles')->where('id',$profileId)->whereIn('institution_id',$ids)->first();
        abort_unless($profile,404);
        DB::table('tagore_alumni_profiles')->where('id',$profileId)->update(['consent_status'=>$d['consent_status'],'updated_at'=>now()]);
        DB::table('tagore_alumni_interactions')->insert([
            'institution_id'=>$profile->institution_id,'alumni_profile_id'=>$profileId,
            'interaction_type'=>'consent','subject'=>'Alumni contact consent updated',
            'details'=>'Consent set to '.$d['consent_status'].'.','status'=>'completed',
            'created_by'=>$request->user()->id,'completed_by'=>$request->user()->id,'completed_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Alumni contact consent updated. Opted-out contacts must be excluded from outreach.');
    }

    public function alumniInteraction(Request $request,int $profileId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate([
            'interaction_type'=>'required|in:call,email,meeting,mentoring,career,event,donation',
            'subject'=>'required|string|max:190','details'=>'nullable|string|max:4000',
            'follow_up_at'=>'nullable|date|after_or_equal:today',
        ]);
        $profile=DB::table('tagore_alumni_profiles')->where('id',$profileId)->whereIn('institution_id',$ids)->first();
        abort_unless($profile,404);
        DB::table('tagore_alumni_interactions')->insert($d+[
            'institution_id'=>$profile->institution_id,'alumni_profile_id'=>$profileId,
            'status'=>'open','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Alumni interaction saved to the follow-up register.');
    }

    public function completeAlumniInteraction(Request $request,int $interactionId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $interaction=DB::table('tagore_alumni_interactions')->where('id',$interactionId)->whereIn('institution_id',$ids)->first();
        abort_unless($interaction,404);
        abort_unless($interaction->status==='open',422,'Only open alumni follow-ups can be completed.');
        DB::table('tagore_alumni_interactions')->where('id',$interactionId)->where('status','open')->update([
            'status'=>'completed','completed_by'=>$request->user()->id,'completed_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Alumni follow-up marked completed.');
    }

    public function registerAlumniEvent(Request $request,int $eventId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['alumni_profile_id'=>'required|integer']);
        $event=DB::table('tagore_alumni_events')->where('id',$eventId)->whereIn('institution_id',$ids)->first();
        abort_unless($event,404);
        $profile=DB::table('tagore_alumni_profiles')->where('id',$d['alumni_profile_id'])
            ->where('institution_id',$event->institution_id)->first();
        abort_unless($profile,422,'Alumni and event must belong to the same institution.');
        $inserted=DB::table('tagore_alumni_event_registrations')->insertOrIgnore([
            'institution_id'=>$event->institution_id,'event_id'=>$eventId,'alumni_profile_id'=>$profile->id,
            'attendance_status'=>'registered','created_by'=>$request->user()->id,
            'registered_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success',$inserted?'Alumni registered for the event.':'This alumni is already registered for the event.');
    }

    public function markAlumniAttendance(Request $request,int $registrationId)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['OWNER','PRINCIPAL','COORDINATOR']);
        $registration=DB::table('tagore_alumni_event_registrations')->where('id',$registrationId)->whereIn('institution_id',$ids)->first();
        abort_unless($registration,404);
        abort_unless($registration->attendance_status==='registered',422,'Only registered alumni can be marked attended.');
        DB::table('tagore_alumni_event_registrations')->where('id',$registrationId)->where('attendance_status','registered')->update([
            'attendance_status'=>'attended','attended_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Alumni event attendance recorded.');
    }

    public function event(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['institution_id'=>'required|integer','title'=>'required|string|max:190','starts_at'=>'required|date','ends_at'=>'nullable|date|after:starts_at','description'=>'nullable|string|max:4000']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_alumni_events')->insert($d+['status'=>'planned','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Alumni event created.');
    }

    public function financePlan(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','ACCOUNTS']);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','amount'=>'required|numeric|min:0','tenure_months'=>'required|integer|min:1','interest_rate'=>'numeric|min:0','processing_fee'=>'numeric|min:0','provider'=>'nullable|string|max:190']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_fee_finance_plans')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Fee financing plan created.');
    }

    public function applyFinance(Request $request)
    {
        $d=$request->validate(['plan_id'=>'required|integer','student_id'=>'required|integer']);
        $plan=DB::table('tagore_fee_finance_plans')->where('id',$d['plan_id'])->where('status','active')->first(); abort_unless($plan,404);
        $student=DB::table('users')->where('id',$d['student_id'])->where('usergroup_id',6)->whereNull('deleted_at')->first(); abort_unless($student,422,'Student not found.');
        $roles=$this->roles($request);
        if (!$roles->contains('OWNER') && !$roles->intersect(['PRINCIPAL','ACCOUNTS','COORDINATOR'])->isNotEmpty()) {
            if ($roles->contains('STUDENT')) abort_unless((int)$request->user()->id===(int)$student->id,403);
            elseif ($roles->contains('PARENT')) abort_unless(DB::table('tagore_parent_students')->where('parent_user_id',$request->user()->id)->where('student_id',$student->id)->where('status','active')->exists(),403);
            else abort(403);
        }

        // A matching student/school pair is not sufficient authorization: staff
        // must also hold an active role in the institution that owns this plan.
        // This closes cross-institution access for principals and accounts users.
        if (!$roles->contains('OWNER')) {
            $hasInstitutionScope = DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
                ->where('ur.user_id', $request->user()->id)
                ->where('ur.institution_id', $plan->institution_id)
                ->where('ur.status', 'active')
                ->where('r.status', 'active')
                ->where('i.status', 'active')
                ->whereNull('i.deleted_at')
                ->where(function ($query) {
                    $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today());
                })
                ->where(function ($query) {
                    $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today());
                })
                ->exists();

            abort_unless($hasInstitutionScope, 403);
        }

        $institutionSchool=DB::table('tagore_institutions')->where('id',$plan->institution_id)->where('status','active')->whereNull('deleted_at')->value('school_id');
        abort_unless($institutionSchool && (int)$institutionSchool===(int)$student->school_id,403);
        $r=$plan->interest_rate/100/12; $n=(int)$plan->tenure_months; $p=(float)$plan->amount;
        $emi=$r>0 ? $p*$r*pow(1+$r,$n)/(pow(1+$r,$n)-1) : $p/$n;
        $id=DB::table('tagore_fee_finance_applications')->insertGetId(['plan_id'=>$plan->id,'student_id'=>$student->id,'principal'=>$p,'emi'=>round($emi,2),'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true,'application_id'=>$id,'emi'=>round($emi,2)]);
    }

    public function page(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['institution_id'=>'required|integer','slug'=>'required|string|max:190','title'=>'required|string|max:190','body'=>'nullable|string','meta_title'=>'nullable|string|max:190','meta_description'=>'nullable|string|max:1000','status'=>'required|in:draft,published']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $d['published_at']=$d['status']==='published'?now():null;
        DB::table('tagore_cms_pages')->updateOrInsert(['institution_id'=>$d['institution_id'],'slug'=>$d['slug']],$d+['created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Website page saved.');
    }

    public function post(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','COORDINATOR','TEACHER']);
        $d=$request->validate(['institution_id'=>'required|integer','group_name'=>'nullable|string|max:100','title'=>'nullable|string|max:190','body'=>'required|string|max:10000','attachment_path'=>'nullable|string|max:1000','status'=>'nullable|in:draft,published']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $status=$d['status'] ?? 'draft';
        unset($d['status']);
        DB::table('tagore_social_posts')->insert($d+['author_id'=>$request->user()->id,'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success',$status==='published' ? 'Internal social post published to the ERP feed.' : 'Social post draft saved. External publishing is not connected.');
    }

    public function aiTestPlan(Request $request)
    {
        [$roles,$ids]=$this->context($request);
        $this->guard($roles,['PRINCIPAL','COORDINATOR']);
        $d=$request->validate([
            'module'=>'required|in:tasks,olympiad,admissions,fees,social,learning',
            'role'=>'required|in:owner,principal,coordinator,teacher,parent,student,accounts,fee-editor,cashier',
            'test_type'=>'required|in:functional,workflow,accessibility,responsive,security',
            'scenario'=>'required|string|max:3000',
        ]);

        $url=trim((string)config('services.ollama.url'));
        $model=trim((string)config('services.ollama.model'));
        if ($url==='' || $model==='') {
            return back()->with('ai_test_plan_status','AI test-plan generation is not enabled yet. Configure OLLAMA_URL to an approved private model host; this ERP server has limited RAM and will not run a model locally.');
        }

        $prompt = "Act as a senior QA engineer for a school ERP. Produce a concise, safe, executable test plan as JSON only. Schema: {\"title\":string,\"preconditions\":string[],\"test_cases\":[{\"name\":string,\"steps\":string[],\"expected\":string[],\"severity\":\"low\"|\"medium\"|\"high\"}],\"risks\":string[]}. Do not include credentials or real student data. Do not recommend destructive actions against production. Module: {$d['module']}; role: {$d['role']}; test type: {$d['test_type']}; scenario: {$d['scenario']}";
        try {
            $response=Http::acceptJson()->timeout(40)->post(rtrim($url,'/').'/api/generate',[
                'model'=>$model,'prompt'=>$prompt,'stream'=>false,'format'=>'json',
                'options'=>['temperature'=>0.2],
            ]);
            if (!$response->successful()) {
                return back()->with('ai_test_plan_status','The configured AI provider returned HTTP '.$response->status().'. Check the private model service and retry.');
            }
            $raw=$response->json('response');
            $plan=is_string($raw) ? json_decode($raw,true) : null;
            if (!is_array($plan) || !isset($plan['test_cases']) || !is_array($plan['test_cases'])) {
                return back()->with('ai_test_plan_status','The AI provider response was not valid test-plan JSON. Retry with a narrower scenario.');
            }
            return back()->with('ai_test_plan',$plan);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('ai_test_plan_status','The AI provider could not be reached. No test was executed and no ERP data was changed.');
        }
    }

    /**
     * Read-only status check for a private Frigate NVR. This endpoint never proxies live streams or exposes API tokens.
     */
    public function cctvStatus(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->guard($roles, ['PRINCIPAL']);
        $respond = function (array $payload, int $httpStatus = 200) use ($request) {
            return $request->expectsJson()
                ? response()->json($payload, $httpStatus)
                : response()->view('tagore.platform.cctv-status', ['status' => $payload], $httpStatus);
        };

        $baseUrl = rtrim(trim((string) config('services.frigate.url')), '/');
        $token = trim((string) config('services.frigate.token'));
        if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return $respond([
                'configured' => false,
                'reachable' => false,
                'message' => 'CCTV analytics is not configured. Set FRIGATE_URL to the private Frigate service URL.',
            ], 503);
        }

        try {
            $client = Http::acceptJson()->timeout(5)->connectTimeout(3);
            if ($token !== '') {
                $client = $client->withToken($token);
            }
            $response = $client->get($baseUrl . '/api/stats');
            if (!$response->successful() || !is_array($response->json())) {
                return $respond([
                    'configured' => true,
                    'reachable' => false,
                    'message' => 'Frigate did not return a valid stats response. Check its private URL, token and service health.',
                ], 502);
            }

            $stats = $response->json();
            $cameras = is_array($stats['cameras'] ?? null) ? $stats['cameras'] : [];
            $detectors = is_array($stats['detectors'] ?? null) ? $stats['detectors'] : [];
            return $respond([
                'configured' => true,
                'reachable' => true,
                'camera_count' => count($cameras),
                'detector_count' => count($detectors),
                'camera_names' => array_slice(array_values(array_filter(array_map('strval', array_keys($cameras)))), 0, 100),
                'message' => 'Private Frigate service is reachable. This check does not verify each camera stream or AI detection accuracy.',
            ]);
        } catch (\Throwable $e) {
            report($e);
            return $respond([
                'configured' => true,
                'reachable' => false,
                'message' => 'Frigate could not be reached from the ERP app. Check the private network, firewall and service status.',
            ], 502);
        }
    }

    public function comment(Request $request,int $postId)
    {
        [$roles,$ids]=$this->context($request);
        $this->guard($roles,['PRINCIPAL','COORDINATOR','TEACHER']);
        $d=$request->validate(['body'=>'required|string|max:4000']);
        $post=DB::table('tagore_social_posts')->where('id',$postId)->whereIn('institution_id',$ids)->first();
        abort_unless($post,404);
        DB::table('tagore_social_comments')->insert(['post_id'=>$postId,'author_id'=>$request->user()->id,'body'=>$d['body'],'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true]);
    }

    public function automation(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','trigger'=>'required|string|max:100','action'=>'required|string|max:100','config_json'=>'nullable|json','schedule'=>'nullable|string|max:100']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_automation_rules')->insert($d+['enabled'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Automation rule saved.');
    }

    public function integration(Request $request)
    {
        [$roles,$ids]=$this->context($request); abort_unless($roles->contains('OWNER'),403);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','provider'=>'required|string|max:100','type'=>'required|string|max:50','config_json'=>'nullable|json']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_integration_configs')->insert($d+['status'=>'configured','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Integration configuration saved.');
    }

    public function creative(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->guard($roles,['PRINCIPAL','COORDINATOR']);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','template_type'=>'required|string|max:80','template_json'=>'nullable|json','brand_json'=>'nullable|json']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_creative_templates')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Creative template saved.');
    }

    private function roles(Request $request)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.user_id',$request->user()->id)->where('ur.status','active')->where('r.status','active')
            ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
            ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
            ->pluck('r.code')->unique()->values();
    }

    private function guard($roles,array $allowed): void { abort_unless($roles->contains('OWNER') || $roles->intersect($allowed)->isNotEmpty(),403); }
    private function context(Request $request): array
    {
        $userId=(int)$request->user()->id;
        $roles=$this->roles($request);
        $ids=$roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id')->map(fn($id)=>(int)$id)->all()
            : DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
                ->join('tagore_institutions as i','i.id','=','ur.institution_id')
                ->where('ur.user_id',$userId)->where('ur.status','active')->where('r.status','active')
                ->where('i.status','active')->whereNull('i.deleted_at')->whereNotNull('ur.institution_id')
                ->where(fn($q)=>$q->whereNull('ur.start_date')->orWhereDate('ur.start_date','<=',today()))
                ->where(fn($q)=>$q->whereNull('ur.end_date')->orWhereDate('ur.end_date','>=',today()))
                ->pluck('ur.institution_id')->map(fn($id)=>(int)$id)->unique()->values()->all();
        return [$roles,$ids];
    }
}
