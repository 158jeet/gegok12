<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\User;

class TagorePrototypeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $groupId = DB::table('tagore_groups')->where('code', 'TAGORE')->value('id') ?: DB::table('tagore_groups')->insertGetId(['name'=>'Tagore Group','code'=>'TAGORE','status'=>'active','created_at'=>$now,'updated_at'=>$now]);
        $roles = [['Owner','OWNER'],['Principal','PRINCIPAL'],['Branch Admin','BRANCH_ADMIN'],['Coordinator','COORDINATOR'],['Teacher','TEACHER'],['Parent','PARENT'],['Student','STUDENT'],['Accounts','ACCOUNTS'],['Cashier','CASHIER'],['HR Manager','HR'],['Fee Editor','FEE_EDITOR'],['CRM Manager','CRM_MANAGER'],['Admissions Counselor','ADMISSIONS'],['Telecaller','TELECALLER'],['Marketing Manager','MARKETING'],['Hostel Operations','HOSTEL'],['Hostel Superintendent','HOSTEL_SUPERINTENDENT'],['Warden','WARDEN'],['Mess Incharge','MESS_INCHARGE'],['Transport Operations','TRANSPORT'],['Transport Incharge','TRANSPORT_INCHARGE']];
        foreach ($roles as [$name,$code]) DB::table('tagore_roles')->updateOrInsert(['code'=>$code],['name'=>$name,'is_system'=>true,'status'=>'active','updated_at'=>$now,'created_at'=>$now]);
        $permissions = [['dashboard','view'],['student','view'],['parent','view'],['attendance','view'],['attendance','manage'],['fee','view'],['fee','manage'],['payment','view'],['payment','refund'],['payment','reconcile'],['payment','export'],['fee','assign'],['fee','remind'],['fee','collect'],['admission','view'],['admission','manage'],['payroll','view'],['payroll','manage'],['leave','view'],['leave','manage'],['result','view'],['result','manage'],['result','publish'],['feedback','view'],['feedback','submit'],['feedback','respond'],['feedback','moderate'],['report','view'],['report','export'],['user','manage'],['scope','manage'],['task','view'],['task','manage'],['fee','edit'],['crm','view'],['crm','manage'],['crm','assign'],['crm','call'],['crm','campaign'],['crm','opportunity'],['crm','case'],['crm','task'],['crm','export'],['hostel','view'],['hostel','manage'],['hostel','attendance'],['hostel','fees'],['hostel','laundry'],['mess','view'],['mess','manage'],['inventory','view'],['inventory','manage'],['transport','view'],['transport','manage'],['vehicle','view'],['vehicle','manage']];
        foreach ($permissions as [$module,$action]) DB::table('tagore_permissions')->updateOrInsert(['module'=>$module,'action'=>$action],['code'=>$module.'.'.$action,'description'=>ucfirst($action).' '.$module,'created_at'=>$now,'updated_at'=>$now]);
        foreach ($roles as [$name,$code]) {
            $roleId=DB::table('tagore_roles')->where('code',$code)->value('id');
            $codes=match($code){
                'OWNER'=>DB::table('tagore_permissions')->pluck('code')->all(),
                'PRINCIPAL'=>['dashboard.view','student.view','parent.view','attendance.view','attendance.manage','fee.view','fee.manage','payment.view','result.view','result.manage','result.publish','payroll.view','payroll.manage','leave.view','leave.manage','feedback.view','feedback.respond','report.view','report.export','task.view','task.manage'],
                // Branch Admin is institution-scoped; it deliberately receives no group-wide owner, scope-management, or payroll-management permissions.
                'BRANCH_ADMIN'=>['dashboard.view','student.view','parent.view','attendance.view','attendance.manage','fee.view','fee.manage','payment.view','payment.reconcile','result.view','result.manage','result.publish','leave.view','leave.manage','feedback.view','feedback.respond','report.view','report.export','task.view','task.manage','admission.view','admission.manage','crm.view','crm.manage','crm.assign','crm.call','crm.task','hostel.view','hostel.manage','hostel.attendance','hostel.fees','hostel.laundry','mess.view','mess.manage','inventory.view','inventory.manage','transport.view','transport.manage','vehicle.view','vehicle.manage'],
                'COORDINATOR'=>['dashboard.view','student.view','parent.view','attendance.view','attendance.manage','result.view','result.manage','feedback.view','feedback.respond','report.view','task.view','task.manage'],
                'TEACHER'=>['dashboard.view','student.view','attendance.view','attendance.manage','result.view','result.manage','feedback.view','report.view','task.view','task.manage'],
                'PARENT'=>['dashboard.view','student.view','attendance.view','fee.view','payment.view','result.view','feedback.view','feedback.submit'],
                'STUDENT'=>['dashboard.view','attendance.view','result.view','feedback.view'],
                'ACCOUNTS'=>['dashboard.view','student.view','fee.view','fee.manage','payment.view','payment.reconcile','payroll.view','payroll.manage','report.view','report.export','task.view','task.manage'],
                'CASHIER'=>['dashboard.view','student.view','parent.view','fee.view','fee.collect','fee.assign','fee.remind','payment.view','payment.export','admission.view','admission.manage'],
                'HR'=>['dashboard.view','attendance.view','attendance.manage','leave.view','leave.manage','payroll.view','payroll.manage','report.view','task.view','task.manage'],
                'FEE_EDITOR'=>['dashboard.view','student.view','fee.view','fee.edit','report.view'],
                'CRM_MANAGER'=>['dashboard.view','admission.view','admission.manage','crm.view','crm.manage','crm.assign','crm.call','crm.campaign','crm.opportunity','crm.case','crm.task','crm.export','report.view','report.export','task.view','task.manage'],
                'ADMISSIONS'=>['dashboard.view','admission.view','admission.manage','crm.view','crm.manage','crm.assign','crm.call','crm.opportunity','crm.task','task.view','task.manage'],
                'TELECALLER'=>['dashboard.view','admission.view','crm.view','crm.call','crm.task','task.view','task.manage'],
                'MARKETING'=>['dashboard.view','admission.view','crm.view','crm.campaign','crm.export','report.view','report.export'],
                'HOSTEL'=>['dashboard.view','student.view','attendance.view','attendance.manage','hostel.view','hostel.manage','hostel.attendance','hostel.fees','hostel.laundry','inventory.view','inventory.manage','report.view','task.view','task.manage'],
                'HOSTEL_SUPERINTENDENT'=>['dashboard.view','student.view','attendance.view','attendance.manage','hostel.view','hostel.manage','hostel.attendance','hostel.fees','hostel.laundry','inventory.view','inventory.manage','report.view','task.view','task.manage'],
                'WARDEN'=>['dashboard.view','student.view','attendance.view','attendance.manage','hostel.view','hostel.attendance','hostel.laundry','report.view','task.view','task.manage'],
                'MESS_INCHARGE'=>['dashboard.view','hostel.view','mess.view','mess.manage','inventory.view','inventory.manage','report.view','task.view','task.manage'],
                'TRANSPORT'=>['dashboard.view','student.view','attendance.view','transport.view','transport.manage','vehicle.view','vehicle.manage','report.view','task.view','task.manage'],
                'TRANSPORT_INCHARGE'=>['dashboard.view','student.view','attendance.view','transport.view','transport.manage','vehicle.view','vehicle.manage','report.view','task.view','task.manage'],
                default=>[]
            };
            foreach($codes as $permissionCode){$permissionId=DB::table('tagore_permissions')->where('code',$permissionCode)->value('id');if($permissionId)DB::table('tagore_role_permissions')->updateOrInsert(['role_id'=>$roleId,'permission_id'=>$permissionId],[]);}
        }
        DB::table('tagore_feedback_categories')->upsert([['name'=>'Academic','code'=>'ACADEMIC','status'=>'active','created_at'=>$now,'updated_at'=>$now],['name'=>'Transport','code'=>'TRANSPORT','status'=>'active','created_at'=>$now,'updated_at'=>$now],['name'=>'General','code'=>'GENERAL','status'=>'active','created_at'=>$now,'updated_at'=>$now]],['code'],['name','status','updated_at']);

        $schoolQuery = DB::table('schools')->whereNull('deleted_at')->orderBy('id');
        if (app()->environment('production')) {
            $configuredSchoolIds = collect(explode(',', (string) config('tagore.school_ids', '')))
                ->map(fn ($id) => (int) trim($id))
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();

            if ($configuredSchoolIds->isNotEmpty()) {
                $foundSchoolIds = DB::table('schools')
                    ->whereNull('deleted_at')
                    ->whereIn('id', $configuredSchoolIds->all())
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->unique();
                if ($foundSchoolIds->count() !== $configuredSchoolIds->count()) {
                    throw new \RuntimeException('TAGORE_SCHOOL_IDS contains a school that is missing or deleted.');
                }
                $schoolQuery->whereIn('id', $configuredSchoolIds->all());
            } else {
                $existingTagoreSchoolIds = DB::table('tagore_institutions')
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->whereNotNull('school_id')
                    ->pluck('school_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();
                if ($existingTagoreSchoolIds->isEmpty()) {
                    throw new \RuntimeException('Set TAGORE_SCHOOL_IDS to the comma-separated school IDs that belong to Tagore Group before the first production bootstrap.');
                }
                $schoolQuery->whereIn('id', $existingTagoreSchoolIds->all());
            }
        } else {
            // Keep the local acceptance fixture intentionally small; production uses an explicit allowlist.
            $schoolQuery->limit(3);
        }

        foreach ($schoolQuery->get() as $school){
            $institutionId=DB::table('tagore_institutions')->where('school_id',$school->id)->value('id');
            if(!$institutionId)$institutionId=DB::table('tagore_institutions')->insertGetId(['tagore_group_id'=>$groupId,'school_id'=>$school->id,'code'=>'TAGORE-'.$school->id,'display_name'=>$school->name,'type'=>'school','status'=>'active','created_at'=>$now,'updated_at'=>$now]);
            foreach(DB::table('users')->where('school_id',$school->id)->whereNull('deleted_at')->get(['id','usergroup_id','email']) as $user){
                // Legacy SiteAdmin/SiteSubadmin groups never auto-grant Tagore OWNER. The explicit Owner fixture is seeded separately.
                // Legacy SchoolAdmin maps to the operational Principal role.
                if ($user->email === 'owner@tagore-demo.local') continue;
                $roleCode=match((int)$user->usergroup_id){3,4=>'PRINCIPAL',5=>'TEACHER',6=>'STUDENT',7=>'PARENT',11=>'ACCOUNTS',default=>null};
                if($roleCode){$roleId=DB::table('tagore_roles')->where('code',$roleCode)->value('id');DB::table('tagore_user_roles')->updateOrInsert(['user_id'=>$user->id,'role_id'=>$roleId,'institution_id'=>$institutionId],['status'=>'active','updated_at'=>$now,'created_at'=>$now]);}
            }
        }
        if(Schema::hasTable('student_parent_links')) foreach(DB::table('student_parent_links')->where('status','active')->get(['parent_id','student_id']) as $link) DB::table('tagore_parent_students')->updateOrInsert(['parent_user_id'=>$link->parent_id,'student_id'=>$link->student_id],['relationship'=>'Guardian','is_primary'=>true,'is_guardian'=>true,'status'=>'active','updated_at'=>$now,'created_at'=>$now]);

        // Prototype organization structure: departments are institution-scoped.
        $departmentMap = [];
        $departmentDefinitions = [
            ['Academic', 'ACADEMIC'],
            ['Administration', 'ADMINISTRATION'],
            ['Accounts', 'ACCOUNTS'],
            ['Admissions & Marketing', 'ADMISSIONS'],
            ['Transport', 'TRANSPORT'],
            ['Hostel', 'HOSTEL'],
            ['IT & Operations', 'IT_OPERATIONS'],
            ['Human Resources', 'HR'],
        ];
        foreach (DB::table('tagore_institutions')->where('status', 'active')->get(['id']) as $institution) {
            foreach ($departmentDefinitions as [$name, $code]) {
                $departmentId = DB::table('tagore_departments')->where('institution_id', $institution->id)->where('code', $code)->value('id');
                if (!$departmentId) {
                    $departmentId = DB::table('tagore_departments')->insertGetId([
                        'institution_id' => $institution->id, 'name' => $name, 'code' => $code,
                        'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                $departmentMap[$institution->id][$code] = $departmentId;
            }
        }

        // Synthetic student/parent identities are test fixtures only and are never
        // created on a production installation.
        if (!app()->environment('production')) {
            $fallbackSchool = DB::table('schools')->whereNull('deleted_at')->orderBy('id')->first(['id']);
            if ($fallbackSchool) {
                $fallbackInstitutionId = DB::table('tagore_institutions')->where('school_id', $fallbackSchool->id)->value('id');

                $fallbackStudent = User::where('email', 'tagore-demo-student@example.com')->first();
                if (!$fallbackStudent) {
                    $fallbackStudent = User::factory()->create([
                        'school_id' => $fallbackSchool->id,
                        'usergroup_id' => 6,
                        'name' => 'Tagore Prototype Student',
                        'email' => 'tagore-demo-student@example.com',
                    ]);
                }

                $fallbackParent = User::where('email', 'tagore-demo-parent@example.com')->first();
                if (!$fallbackParent) {
                    $fallbackParent = User::factory()->create([
                        'school_id' => $fallbackSchool->id,
                        'usergroup_id' => 7,
                        'name' => 'Tagore Prototype Parent',
                        'email' => 'tagore-demo-parent@example.com',
                    ]);
                }

                foreach ([[$fallbackStudent, 'STUDENT'], [$fallbackParent, 'PARENT']] as [$user, $roleCode]) {
                    $roleId = DB::table('tagore_roles')->where('code', $roleCode)->value('id');
                    DB::table('tagore_user_roles')->updateOrInsert(
                        ['user_id' => $user->id, 'role_id' => $roleId, 'institution_id' => $fallbackInstitutionId],
                        ['status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                    );
                }

                DB::table('tagore_parent_students')->updateOrInsert(
                    ['parent_user_id' => $fallbackParent->id, 'student_id' => $fallbackStudent->id],
                    ['relationship' => 'Guardian', 'is_primary' => true, 'is_guardian' => true, 'status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        foreach (DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.status', 'active')
            ->get(['ur.user_id', 'ur.institution_id', 'r.code as role_code']) as $membership) {
            if (!$membership->institution_id || !isset($departmentMap[$membership->institution_id])) continue;
            $departmentCode = match ($membership->role_code) {
                'TEACHER' => 'ACADEMIC',
                'ACCOUNTS' => 'ACCOUNTS',
                'OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR' => 'ADMINISTRATION',
                'CRM_MANAGER', 'ADMISSIONS', 'TELECALLER', 'MARKETING' => 'ADMISSIONS',
                default => null,
            };
            if (!$departmentCode) continue;
            $departmentId = $departmentMap[$membership->institution_id][$departmentCode] ?? null;
            if ($departmentId) {
                DB::table('tagore_user_departments')->updateOrInsert(
                    ['department_id' => $departmentId, 'user_id' => $membership->user_id],
                    ['designation' => ucfirst(strtolower($membership->role_code)), 'is_primary' => true, 'status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        if (!DB::table('tagore_parent_students')->where('status', 'active')->exists()) {
            $parent = DB::table('users')->where('usergroup_id', 7)->whereNull('deleted_at')->orderBy('id')->first(['id', 'school_id']);
            $student = DB::table('users')->where('usergroup_id', 6)->where('school_id', $parent?->school_id)->whereNull('deleted_at')->orderBy('id')->first(['id']);
            if ($parent && $student) {
                DB::table('tagore_parent_students')->updateOrInsert(
                    ['parent_user_id' => $parent->id, 'student_id' => $student->id],
                    ['relationship' => 'Guardian', 'is_primary' => true, 'is_guardian' => true, 'status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        // Ensure the deterministic first parent fixture used by E2E tests has a linked child.
        $defaultStudent = DB::table('users')->where('usergroup_id', 6)->whereNull('deleted_at')->orderBy('id')->first(['id', 'school_id']);
        if ($defaultStudent) {
            foreach (DB::table('users')->where('usergroup_id', 7)->whereNull('deleted_at')->orderBy('id')->get(['id', 'school_id']) as $parent) {
                $hasLink = DB::table('tagore_parent_students')
                    ->where('parent_user_id', $parent->id)
                    ->where('status', 'active')
                    ->exists();
                if (!$hasLink && (int) $parent->school_id === (int) $defaultStudent->school_id) {
                    DB::table('tagore_parent_students')->updateOrInsert(
                        ['parent_user_id' => $parent->id, 'student_id' => $defaultStudent->id],
                        ['relationship' => 'Guardian', 'is_primary' => true, 'is_guardian' => true, 'status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                    );
                }
            }
        }

        foreach(DB::table('users')->where('usergroup_id',6)->whereNull('deleted_at')->orderBy('id')->limit(12)->get(['id','school_id']) as $student){
            $institutionId=DB::table('tagore_institutions')->where('school_id',$student->school_id)->value('id');if(!$institutionId)continue;
            if(!DB::table('tagore_fee_obligations')->where('student_id',$student->id)->exists())DB::table('tagore_fee_obligations')->insert(['student_id'=>$student->id,'institution_id'=>$institutionId,'due_date'=>$now->copy()->addDays(20)->toDateString(),'gross_amount'=>45000,'discount_amount'=>5000,'concession_amount'=>0,'net_amount'=>40000,'paid_amount'=>20000,'outstanding_amount'=>20000,'status'=>'partial','created_at'=>$now,'updated_at'=>$now]);
            if(!DB::table('tagore_results')->where('student_id',$student->id)->exists())foreach([['Unit Test 1','English',78,'B+'],['Unit Test 1','Mathematics',91,'A+'],['Unit Test 1','Science',84,'A']] as [$exam,$subject,$marks,$grade])DB::table('tagore_results')->insert(['student_id'=>$student->id,'institution_id'=>$institutionId,'exam_name'=>$exam,'subject'=>$subject,'marks'=>$marks,'max_marks'=>100,'grade'=>$grade,'status'=>'published','created_at'=>$now,'updated_at'=>$now]);
        }
    }
}
